<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\CourseEnrollment;
use App\Models\CourseLesson;
use App\Models\LessonProgress;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StudentLearningController extends Controller
{
    /**
     * Enroll the logged-in student in a course or a specific batch.
     * Payment is intentionally not required in this temporary version.
     */
    public function enroll(Request $request): JsonResponse
    {
        $data = $request->validate([
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'batch_id' => ['nullable', 'integer', 'exists:batches,id'],
        ]);

        $course = Course::whereKey($data['course_id'])
            ->where('status', 'Active')
            ->firstOrFail();

        $batch = null;

        if (!empty($data['batch_id'])) {
            $batch = Batch::whereKey($data['batch_id'])
                ->where('course_id', $course->id)
                ->whereIn('status', [
                    'Enrolling Open',
                    'Filling Fast',
                    'Few Seats Left',
                ])
                ->firstOrFail();
        }

        $enrollment = DB::transaction(function () use (
            $request,
            $course,
            $batch
        ) {
            $existing = CourseEnrollment::where(
                'user_id',
                $request->user()->id
            )
                ->where('course_id', $course->id)
                ->whereIn('status', ['active', 'completed'])
                ->lockForUpdate()
                ->first();

            if ($existing) {
                if ($batch && !$existing->batch_id) {
                    $existing->update([
                        'batch_id' => $batch->id,
                    ]);
                }

                return $existing->load(['course', 'batch']);
            }

            return CourseEnrollment::create([
                'user_id' => $request->user()->id,
                'course_id' => $course->id,
                'batch_id' => $batch?->id,
                'status' => 'active',
                'enrolled_at' => now(),
            ])->load(['course', 'batch']);
        });

        return response()->json([
            'success' => true,
            'message' => 'You are enrolled successfully.',
            'data' => $enrollment,
        ], 201);
    }

    /**
     * Return dashboard data belonging only to the authenticated student.
     */
    public function dashboard(Request $request): JsonResponse
    {
        $user = $request->user();

        $enrollments = CourseEnrollment::with([
            'course.sections.lessons' => fn ($query) => $query->where(
                'status',
                'published'
            ),
            'batch',
            'progress',
            'certificate.course',
        ])
            ->where('user_id', $user->id)
            ->whereIn('status', ['active', 'completed'])
            ->latest('enrolled_at')
            ->get();

        $courses = $enrollments->map(function ($enrollment) use ($user) {
            $lessons = $enrollment->course->sections->flatMap->lessons;

            $progressByLesson = $enrollment->progress
                ->keyBy('course_lesson_id');

            $totalLessons = $lessons->count();

            $completed = $lessons->filter(
                fn ($lesson) => (bool) optional(
                    $progressByLesson->get($lesson->id)
                )->is_completed
            )->count();

            $duration = $lessons->sum(
                fn ($lesson) => (int) ($lesson->duration_seconds ?? 0)
            );

            $watched = min(
                $duration,
                $enrollment->progress->sum('watched_seconds')
            );

            $lessonQuizProgress = $lessons->map(function ($lesson) use ($user) {
                $lessonQuizzes = Quiz::query()
                    ->where('course_lesson_id', $lesson->id)
                    ->where('status', 'published')
                    ->get(['id', 'title', 'passing_marks']);

                return [
                    'lesson_id' => (int) $lesson->id,
                    'quizzes' => $lessonQuizzes->map(function ($quiz) use ($user) {
                        $passedAttempt = QuizAttempt::query()
                            ->where('quiz_id', $quiz->id)
                            ->where('user_id', $user->id)
                            ->whereIn('status', ['submitted', 'expired'])
                            ->where('score', '>=', $quiz->passing_marks)
                            ->latest('submitted_at')
                            ->first(['id', 'score', 'submitted_at']);

                        $latestAttempt = QuizAttempt::query()
                            ->where('quiz_id', $quiz->id)
                            ->where('user_id', $user->id)
                            ->whereIn('status', ['submitted', 'expired'])
                            ->latest('submitted_at')
                            ->first(['id', 'score', 'status', 'submitted_at']);

                        return [
                            'quiz_id' => (int) $quiz->id,
                            'title' => $quiz->title,
                            'passed' => (bool) $passedAttempt,
                            'latest_score' => $latestAttempt?->score,
                            'attempt_id' => $latestAttempt?->id,
                        ];
                    })->values(),
                ];
            })->values();

            // A lesson is effectively complete only when its video progress
            // is complete and every published quiz assigned to it is passed.
            $lessonCompletion = $lessons->mapWithKeys(function ($lesson) use (
                $progressByLesson,
                $lessonQuizProgress
            ) {
                $quizProgress = $lessonQuizProgress->first(
                    fn ($item) => (int) $item['lesson_id'] === (int) $lesson->id
                );

                $allQuizzesPassed = collect($quizProgress['quizzes'] ?? [])
                    ->every(fn ($quiz) => (bool) $quiz['passed']);

                return [
                    $lesson->id => (bool) optional(
                        $progressByLesson->get($lesson->id)
                    )->is_completed && $allQuizzesPassed,
                ];
            });

            $completed = $lessonCompletion->filter()->count();

            return [
                'enrollment_id' => $enrollment->id,

                'course' => [
                    'id' => $enrollment->course->id,
                    'course_name' => $enrollment->course->course_name,
                    'slug' => $enrollment->course->slug,
                ],

                'batch' => $enrollment->batch ? [
                    'id' => $enrollment->batch->id,
                    'batch_name' => $enrollment->batch->batch_name,
                    'start_date' => $enrollment->batch->start_date,
                    'end_date' => $enrollment->batch->end_date,
                    'status' => $enrollment->batch->status,
                ] : null,

                'status' => $enrollment->status,
                'total_lessons' => $totalLessons,
                'completed_lessons' => $completed,
                'pending_lessons' => max(0, $totalLessons - $completed),

                'progress_percent' => $totalLessons
                    ? (int) round(($completed / $totalLessons) * 100)
                    : 0,

                'video_duration_seconds' => $duration,
                'watched_seconds' => $watched,
                'remaining_seconds' => max(0, $duration - $watched),

                'pending_activities' => $lessons
                    ->filter(
                        fn ($lesson) => !($lessonCompletion[$lesson->id] ?? false)
                    )
                    ->map(fn ($lesson) => [
                        'lesson_id' => $lesson->id,
                        'title' => $lesson->title,
                    ])
                    ->values(),

                'completed_lesson_ids' => $lessonCompletion
                    ->filter()
                    ->keys()
                    ->values(),

                // Per-lesson progress, including the saved video position.
                'lesson_progress' => $enrollment->progress
                    ->map(fn ($progress) => [
                        'lesson_id' => (int) $progress->course_lesson_id,
                        'watched_seconds' => (int) $progress->watched_seconds,
                        'last_position_seconds' => (int) $progress->last_position_seconds,
                        'progress_percent' => (int) $progress->progress_percent,
                        'is_completed' => (bool) ($lessonCompletion[$progress->course_lesson_id] ?? false),
                    ])
                    ->values(),

                'lesson_quiz_progress' => $lessonQuizProgress,

                'completed_videos' => $completed,
                'pending_videos' => max(0, $totalLessons - $completed),

                'certificate' => $enrollment->certificate
                    ? $this->certificateData($enrollment->certificate)
                    : null,
            ];
        });

        $courseIds = $enrollments->pluck('course_id')->unique();

        // Existing Course Quiz history.
        // $quizAttempts = QuizAttempt::with(
        //     'quiz:id,title,course_id,batch_id'
        // )
        $quizAttempts = QuizAttempt::with(
            'quiz:id,title,course_id,batch_id,passing_marks'
        )
            ->where('user_id', $user->id)
            ->whereHas('quiz', function ($query) use (
                $courseIds,
                $enrollments
            ) {
                $query->whereIn('course_id', $courseIds)
                    ->orWhereIn(
                        'batch_id',
                        $enrollments->pluck('batch_id')->filter()
                    );
            })
            ->latest('submitted_at')
            ->limit(30)
            ->get()
            ->map(fn ($attempt) => [
                'id' => $attempt->id,
                'title' => $attempt->quiz?->title,
                'score' => (float) $attempt->score,
                'status' => $attempt->status,
                'submitted_at' => $attempt->submitted_at,
                'correct_answers' => $attempt->correct_answers,
                'wrong_answers' => $attempt->wrong_answers,
                'unanswered' => $attempt->unanswered,

                'passed' => $attempt->quiz
                    && (float) $attempt->score >=
                        (float) $attempt->quiz->passing_marks,

                'mode' => 'Course Quiz',
            ]);

        // Existing Assessment Quiz history.
        $assessmentAttempts = \App\Models\AssessmentAttempt::with(
            'quiz:id,title,mode,passing_marks'
        )
            ->where('user_id', $user->id)
            ->latest('submitted_at')
            ->limit(30)
            ->get()
            ->map(fn ($attempt) => [
                'id' => $attempt->id,
                'title' => $attempt->quiz?->title,
                'score' => (float) $attempt->score,
                'status' => $attempt->status,
                'submitted_at' => $attempt->submitted_at,
                'correct_answers' => $attempt->correct_answers,
                'wrong_answers' => $attempt->wrong_answers,
                'unanswered' => $attempt->unanswered,

                'passed' => $attempt->quiz
                    && (float) $attempt->score >=
                        (float) $attempt->quiz->passing_marks,

                'mode' => $attempt->quiz?->mode === 'practice'
                    ? 'Practice Mode'
                    : 'Exam Mode',
            ]);

        $certificates = CourseCertificate::with([
            'course:id,course_name',
            'enrollment',
        ])
            ->where('user_id', $user->id)
            ->where('status', 'issued')
            ->latest('issue_date')
            ->get()
            ->map(fn ($certificate) => $this->certificateData($certificate));

        return response()->json([
            'success' => true,

            'data' => [
                'student' => [
                    'name' => $user->name,
                    'email' => $user->email,
                ],

                'summary' => [
                    'courses_enrolled' => $enrollments->count(),

                    'courses_completed' => $enrollments
                        ->where('status', 'completed')
                        ->count(),

                    'courses_in_progress' => $enrollments
                        ->where('status', 'active')
                        ->count(),

                    'video_hours_watched' => round(
                        $enrollments->sum(
                            fn ($enrollment) => $enrollment->progress->sum(
                                'watched_seconds'
                            )
                        ) / 3600,
                        1
                    ),

                    'certificates_earned' => $certificates->count(),
                ],

                'courses' => $courses,
                'course_quiz_history' => $quizAttempts,
                'assessment_quiz_history' => $assessmentAttempts,
                'certificates' => $certificates,
            ],
        ]);
    }

    /**
     * Save video watch progress and playback position.
     */
    public function updateProgress(
        Request $request,
        CourseEnrollment $enrollment,
        CourseLesson $lesson
    ): JsonResponse {
        abort_unless(
            (int) $enrollment->user_id === (int) $request->user()->id,
            404
        );

        abort_unless(
            in_array($enrollment->status, ['active', 'completed'], true),
            403
        );

        abort_unless(
            (int) $lesson->section()->value('course_id') ===
                (int) $enrollment->course_id,
            404
        );

        abort_unless($lesson->status === 'published', 404);

        $data = $request->validate([
            'watched_seconds' => [
                'sometimes',
                'integer',
                'min:0',
                'max:30',
            ],
            'position_seconds' => [
                'required',
                'integer',
                'min:0',
            ],
        ]);

        $duration = max(0, (int) $lesson->duration_seconds);
        $position = (int) $data['position_seconds'];

        if ($duration > 0) {
            $position = min($position, $duration);
        }

        $progress = LessonProgress::firstOrNew([
            'enrollment_id' => $enrollment->id,
            'course_lesson_id' => $lesson->id,
        ]);

        $watchedDelta = (int) ($data['watched_seconds'] ?? 0);

        $progress->watched_seconds = $duration > 0
            ? min(
                $duration,
                (int) $progress->watched_seconds + $watchedDelta
            )
            : (int) $progress->watched_seconds + $watchedDelta;

        $progress->last_position_seconds = $position;

        $progress->progress_percent = $duration > 0
            ? min(
                100,
                (int) floor(
                    ($progress->watched_seconds / $duration) * 100
                )
            )
            : 0;

        $progress->last_watched_at = now();

        $requiredQuizzes = Quiz::query()
            ->where('course_lesson_id', $lesson->id)
            ->where('status', 'published')
            ->get(['id', 'passing_marks']);

        $allRequiredQuizzesPassed = $requiredQuizzes->every(function ($quiz) use ($request) {
            return QuizAttempt::query()
                ->where('quiz_id', $quiz->id)
                ->where('user_id', $request->user()->id)
                ->whereIn('status', ['submitted', 'expired'])
                ->where('score', '>=', $quiz->passing_marks)
                ->exists();
        });

        $videoRequirementMet = $duration > 0
            && $progress->watched_seconds >= ceil($duration * 0.90);

        if ($videoRequirementMet && $allRequiredQuizzesPassed) {
            $progress->is_completed = true;
            $progress->completed_at = $progress->completed_at ?? now();
            $progress->progress_percent = 100;
        } elseif (!$allRequiredQuizzesPassed) {
            $progress->is_completed = false;
            $progress->completed_at = null;
            $progress->progress_percent = min(99, (int) $progress->progress_percent);
        }

        $progress->save();

        $this->checkCompletion($enrollment);

        return response()->json([
            'success' => true,
            'data' => [
                'lesson_id' => $lesson->id,
                'watched_seconds' => $progress->watched_seconds,
                'last_position_seconds' => $progress->last_position_seconds,
                'progress_percent' => $progress->progress_percent,
                'is_completed' => $progress->is_completed,
            ],
        ]);
    }

    /**
     * List certificates belonging to the authenticated student.
     */
    public function certificates(Request $request): JsonResponse
    {
        $items = CourseCertificate::with(
            'course:id,course_name'
        )
            ->where('user_id', $request->user()->id)
            ->where('status', 'issued')
            ->latest('issue_date')
            ->get()
            ->map(fn ($certificate) => $this->certificateData($certificate));

        return response()->json([
            'success' => true,
            'data' => $items,
        ]);
    }

    /**
     * Download a certificate. Only its owner can access it.
     */
    public function downloadCertificate(
        Request $request,
        CourseCertificate $certificate
    ): StreamedResponse {
        abort_unless(
            (int) $certificate->user_id ===
                (int) $request->user()->id
            && $certificate->status === 'issued',
            404
        );

        $certificate->load(['user', 'course']);

        $frontendUrl = rtrim(
            config(
                'app.frontend_url',
                env(
                    'FRONTEND_URL',
                    'https://learningacademy.networx256.com'
                )
            ),
            '/'
        );

        $html = view('certificates.student', [
            'certificate' => $certificate,
            'verificationUrl' => $frontendUrl.
                '/verify-certificate/'.
                $certificate->verification_token,
        ])->render();

        return response()->streamDownload(
            fn () => print ($html),
            'certificate-'.
                $certificate->certificate_number.
                '.html',
            [
                'Content-Type' => 'text/html; charset=UTF-8',
            ]
        );
    }

    /**
     * Public certificate verification endpoint.
     */
    public function verifyCertificate(string $token): JsonResponse
    {
        $certificate = CourseCertificate::with([
            'user:id,name',
            'course:id,course_name',
        ])
            ->where('verification_token', $token)
            ->firstOrFail();

        return response()->json([
            'success' => true,

            'data' => [
                'valid' => $certificate->status === 'issued',
                'certificate_number' => $certificate->certificate_number,
                'student_name' => $certificate->user->name,
                'course_name' => $certificate->course->course_name,
                'completion_date' => $certificate->completion_date,
                'issue_date' => $certificate->issue_date,
                'status' => $certificate->status,
            ],
        ]);
    }

    /**
     * Mark an enrollment complete and issue its certificate
     * when all published course lessons are completed.
     */
    private function checkCompletion(
        CourseEnrollment $enrollment
    ): void {
        $lessons = CourseLesson::whereHas(
            'section',
            fn ($query) => $query->where(
                'course_id',
                $enrollment->course_id
            )
        )
            ->where('status', 'published')
            ->get(['id']);

        if ($lessons->isEmpty()) {
            return;
        }

        $completedCount = LessonProgress::where(
            'enrollment_id',
            $enrollment->id
        )
            ->where('is_completed', true)
            ->whereIn('course_lesson_id', $lessons->pluck('id'))
            ->count();

        if ($completedCount < $lessons->count()) {
            return;
        }

        $hasUnpassedRequiredQuiz = Quiz::query()
            ->whereIn('course_lesson_id', $lessons->pluck('id'))
            ->where('status', 'published')
            ->get(['id', 'passing_marks'])
            ->contains(function ($quiz) use ($enrollment) {
                return !QuizAttempt::query()
                    ->where('quiz_id', $quiz->id)
                    ->where('user_id', $enrollment->user_id)
                    ->whereIn('status', ['submitted', 'expired'])
                    ->where('score', '>=', $quiz->passing_marks)
                    ->exists();
            });

        if ($hasUnpassedRequiredQuiz) {
            return;
        }

        $enrollment->update([
            'status' => 'completed',
            'completed_at' => $enrollment->completed_at ?? now(),
        ]);

        if (!$enrollment->certificate()->exists()) {
            do {
                $number = (string) random_int(
                    1000000000,
                    9999999999
                );
            } while (
                CourseCertificate::where(
                    'certificate_number',
                    $number
                )->exists()
            );

            CourseCertificate::create([
                'enrollment_id' => $enrollment->id,
                'user_id' => $enrollment->user_id,
                'course_id' => $enrollment->course_id,
                'certificate_number' => $number,
                'verification_token' => Str::random(48),
                'completion_date' => now()->toDateString(),
                'issue_date' => now()->toDateString(),
                'status' => 'issued',
            ]);
        }
    }

    /**
     * Format certificate data for API responses.
     */
    private function certificateData(
        CourseCertificate $certificate
    ): array {
        return [
            'id' => $certificate->id,
            'certificate_number' => $certificate->certificate_number,
            'verification_token' => $certificate->verification_token,
            'course_name' => $certificate->course?->course_name,
            'completion_date' => $certificate->completion_date,
            'issue_date' => $certificate->issue_date,
            'status' => $certificate->status,
            'download_url' => url(
                '/api/student/certificates/'.
                $certificate->id.
                '/download'
            ),
        ];
    }
}
