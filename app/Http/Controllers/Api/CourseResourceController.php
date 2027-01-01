<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CourseEnrollment;
use App\Models\CourseLesson;
use App\Models\CourseResource;
use App\Models\CourseSection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Process\Process;
class CourseResourceController extends Controller
{
    private const DOCUMENT_EXTENSIONS = [
        'pdf',
        'ppt',
        'pptx',
        'doc',
        'docx',
        'xls',
        'xlsx',
    ];

    /*
    |--------------------------------------------------------------------------
    | ADMIN / TEACHER
    |--------------------------------------------------------------------------
    */

    public function sectionIndex(CourseSection $section): JsonResponse
    {
        $this->ensureStaffAccess($section);

        return response()->json([
            'success' => true,
            'data' => $section->resources()
                ->orderBy('sort_order')
                ->get(),
        ]);
    }

    public function lessonIndex(
        CourseSection $section,
        CourseLesson $lesson
    ): JsonResponse {
        $this->ensureStaffAccess($section);
        $this->ensureLessonBelongsToSection($section, $lesson);

        return response()->json([
            'success' => true,
            'data' => $lesson->resources()
                ->orderBy('sort_order')
                ->get(),
        ]);
    }

    public function storeSection(
        Request $request,
        CourseSection $section
    ): JsonResponse {
        $this->ensureStaffAccess($section);

        return $this->storeResource($request, $section, null);
    }

    public function storeLesson(
        Request $request,
        CourseSection $section,
        CourseLesson $lesson
    ): JsonResponse {
        $this->ensureStaffAccess($section);
        $this->ensureLessonBelongsToSection($section, $lesson);

        return $this->storeResource($request, $section, $lesson);
    }

    public function destroy(
        CourseSection $section,
        CourseResource $resource
    ): JsonResponse {
        $this->ensureStaffAccess($section);

        $belongsToSection =
            (int) $resource->course_section_id === (int) $section->id
            || (int) $resource->lesson?->course_section_id === (int) $section->id;

        abort_unless($belongsToSection, 404);

        Storage::disk('local')->delete($resource->storage_path);

        $resource->delete();

        return response()->json([
            'success' => true,
            'message' => 'Resource deleted successfully.',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | STUDENT RESOURCE LISTING
    |--------------------------------------------------------------------------
    */

    public function studentSectionIndex(
        CourseSection $section
    ): JsonResponse {
        $this->ensureStudentEnrollment($section);

        $resources = $section->resources()
            ->orderBy('sort_order')
            ->get()
            ->map(fn (CourseResource $resource) => $this->studentResourceData($resource)
            );

        return response()->json([
            'success' => true,
            'data' => $resources,
        ]);
    }

    public function studentLessonIndex(
        CourseSection $section,
        CourseLesson $lesson
    ): JsonResponse {
        $this->ensureStudentEnrollment($section);
        $this->ensureLessonBelongsToSection($section, $lesson);

        abort_unless($lesson->status === 'published', 404);

        $resources = $lesson->resources()
            ->orderBy('sort_order')
            ->get()
            ->map(fn (CourseResource $resource) => $this->studentResourceData($resource)
            );

        return response()->json([
            'success' => true,
            'data' => $resources,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | STUDENT DOCUMENT DOWNLOAD
    |--------------------------------------------------------------------------
    */

    public function download(
        CourseResource $resource
    ): BinaryFileResponse {
        abort_unless(
            $resource->resource_type === 'document',
            404
        );

        $this->ensureStudentResourceAccess($resource);

        $disk = Storage::disk('local');

        abort_unless(
            $disk->exists($resource->storage_path),
            404
        );

        return response()->download(
            $disk->path($resource->storage_path),
            $resource->original_name,
            [
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | STUDENT DOCUMENT PREVIEW
    |--------------------------------------------------------------------------
    */

    public function preview(
        CourseResource $resource
    ): Response {
        abort_unless(
            $resource->resource_type === 'document',
            404
        );

        $this->ensureStudentResourceAccess($resource);

        $disk = Storage::disk('local');

        abort_unless(
            $disk->exists($resource->storage_path),
            404
        );

        $extension = strtolower(
            pathinfo($resource->original_name, PATHINFO_EXTENSION)
        );

        abort_unless(
            in_array($extension, self::DOCUMENT_EXTENSIONS, true),
            415,
            'Unsupported document format.'
        );

        // PDF files can be displayed directly.
        if ($extension === 'pdf') {
            return response(
                $disk->get($resource->storage_path),
                200,
                [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename="document.pdf"',
                    'Cache-Control' => 'private, no-store',
                    'X-Content-Type-Options' => 'nosniff',
                ]
            );
        }

        // Office documents must be converted to PDF.
        $sourcePath = $disk->path($resource->storage_path);

        $previewDirectory = storage_path(
            'app/course-resource-previews/'.bin2hex(random_bytes(8))
        );

        if (!mkdir($previewDirectory, 0755, true) && !is_dir($previewDirectory)) {
            abort(500, 'Unable to prepare document preview.');
        }

        $convertedPath = $previewDirectory.DIRECTORY_SEPARATOR
            .pathinfo($resource->original_name, PATHINFO_FILENAME)
            .'.pdf';

        try {
            $process = new Process([
                'libreoffice',
                '--headless',
                '--convert-to',
                'pdf',
                '--outdir',
                $previewDirectory,
                $sourcePath,
            ]);

            $process->setTimeout(120);
            $process->run();

            abort_unless(
                $process->isSuccessful() && is_file($convertedPath),
                422,
                'Unable to convert this document for preview.'
            );

            $pdfContent = file_get_contents($convertedPath);

            abort_unless(
                $pdfContent !== false,
                500,
                'Unable to read the converted document.'
            );

            return response(
                $pdfContent,
                200,
                [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => 'inline; filename="document.pdf"',
                    'Cache-Control' => 'private, no-store',
                    'X-Content-Type-Options' => 'nosniff',
                ]
            );
        } finally {
            if (is_file($convertedPath)) {
                @unlink($convertedPath);
            }

            if (is_dir($previewDirectory)) {
                @rmdir($previewDirectory);
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | STUDENT INTERACTIVE HTML ACTIVITY
    |--------------------------------------------------------------------------
    */

    public function activity(
        CourseResource $resource
    ): Response {
        abort_unless(
            $resource->resource_type === 'interactive',
            404
        );

        $this->ensureStudentResourceAccess($resource);

        $disk = Storage::disk('local');

        abort_unless(
            $disk->exists($resource->storage_path),
            404
        );

        return response(
            $disk->get($resource->storage_path),
            200,
            [
                'Content-Type' => 'text/html; charset=UTF-8',

                'Content-Disposition' => 'inline; filename="activity.html"',

                'Content-Security-Policy' => 'sandbox allow-scripts allow-forms; '
                    ."default-src 'self' data: blob:; "
                    ."img-src 'self' data: blob:; "
                    ."style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; "
                    ."font-src 'self' https://fonts.gstatic.com data:; "
                    ."script-src 'self' 'unsafe-inline'; "
                    ."connect-src 'none'; "
                    ."frame-ancestors 'self'",

                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | COMMON RESOURCE UPLOAD
    |--------------------------------------------------------------------------
    */

    private function storeResource(
        Request $request,
        CourseSection $section,
        ?CourseLesson $lesson
    ): JsonResponse {
        $validated = $request->validate([
            'title' => [
                'required',
                'string',
                'max:255',
            ],

            'resource_type' => [
                'required',
                Rule::in([
                    'document',
                    'interactive',
                ]),
            ],

            'file' => [
                'required',
                'file',
                'max:51200',
            ],
        ]);

        $file = $request->file('file');

        $extension = strtolower(
            $file->getClientOriginalExtension()
        );

        $resourceType = $validated['resource_type'];

        if ($resourceType === 'interactive') {
            abort_unless(
                $extension === 'html',
                422,
                'Only HTML files are allowed for interactive activities.'
            );

            abort_unless(
                in_array(
                    $file->getMimeType(),
                    [
                        'text/html',
                        'text/plain',
                        'application/octet-stream',
                    ],
                    true
                ),
                422,
                'Invalid HTML activity file.'
            );

            $directory = 'course-resources/activities';
        } else {
            abort_unless(
                in_array(
                    $extension,
                    self::DOCUMENT_EXTENSIONS,
                    true
                ),
                422,
                'Unsupported document format.'
            );

            $directory = 'course-resources/documents';
        }

        $path = $file->store($directory, 'local');

        abort_unless(
            $path,
            500,
            'Unable to store resource.'
        );

        try {
            $resource = DB::transaction(function () use (
                $section,
                $lesson,
                $file,
                $path,
                $validated,
                $resourceType
            ) {
                return CourseResource::create([
                    'course_section_id' => $lesson ? null : $section->id,

                    'course_lesson_id' => $lesson?->id,

                    'resource_type' => $resourceType,

                    'title' => trim($validated['title']),

                    'original_name' => $file->getClientOriginalName(),

                    'storage_path' => $path,

                    'mime_type' => $file->getMimeType(),

                    'file_size' => $file->getSize(),

                    'sort_order' => 0,
                ]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);

            throw $exception;
        }

        return response()->json([
            'success' => true,
            'message' => 'Resource uploaded successfully.',
            'data' => $resource,
        ], 201);
    }

    /*
    |--------------------------------------------------------------------------
    | ACCESS CHECKS
    |--------------------------------------------------------------------------
    */

    private function ensureStaffAccess(
        CourseSection $section
    ): void {
        $user = request()->user();

        abort_unless(
            $user
            && $user->isStaff()
            && (
                $user->isAdmin()
                || (int) $section->course?->owner_id === (int) $user->id
            ),
            404
        );
    }

    private function ensureLessonBelongsToSection(
        CourseSection $section,
        CourseLesson $lesson
    ): void {
        abort_unless(
            (int) $lesson->course_section_id === (int) $section->id,
            404
        );
    }

    private function ensureStudentEnrollment(
        CourseSection $section
    ): void {
        $user = request()->user();

        abort_unless(
            $user && $user->isStudent(),
            403
        );

        $enrolled = CourseEnrollment::query()
            ->where('user_id', $user->id)
            ->where('course_id', $section->course_id)
            ->whereIn('status', [
                'active',
                'completed',
            ])
            ->exists();

        abort_unless(
            $enrolled,
            403,
            'You are not enrolled in this course.'
        );

        abort_unless(
            $section->status === 'published',
            404
        );
    }

    private function ensureStudentResourceAccess(
        CourseResource $resource
    ): void {
        $user = request()->user();

        abort_unless(
            $user && $user->isStudent(),
            403
        );

        $section = $resource->section
            ?? $resource->lesson?->section;

        abort_unless(
            $section && $section->status === 'published',
            404
        );

        $this->ensureStudentEnrollment($section);

        if ($resource->lesson) {
            abort_unless(
                $resource->lesson->status === 'published',
                404
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | STUDENT RESPONSE DATA
    |--------------------------------------------------------------------------
    */

    private function studentResourceData(
        CourseResource $resource
    ): array {
        return [
            'id' => $resource->id,
            'title' => $resource->title,
            'original_name' => $resource->original_name,
            'resource_type' => $resource->resource_type,
            'mime_type' => $resource->mime_type,
            'file_size' => $resource->file_size,

            'download_url' => $resource->resource_type === 'document'
                    ? route(
                        'student.course-resources.download',
                        $resource
                    )
                    : null,

            'activity_url' => $resource->resource_type === 'interactive'
                    ? route(
                        'student.course-resources.activity',
                        $resource
                    )
                    : null,

            'preview_url' => $resource->resource_type === 'document'
             ? route(
                 'student.course-resources.preview',
                 $resource
             )
             : null,
        ];
    }
}
