<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreAssessmentQuizRequest;
use App\Http\Requests\UpdateAssessmentQuizRequest;
use App\Models\AssessmentQuiz;
use App\Services\AssessmentQuizService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AssessmentQuizController extends Controller
{
    public function __construct(
        private readonly AssessmentQuizService $service
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->service
                ->visibleToStaff($request->user())
                ->paginate(20),
        ]);
    }

    public function store(
        StoreAssessmentQuizRequest $request
    ): JsonResponse {
        $quiz = $this->service->create(
            $request->validated(),
            $request->user()
        );

        return response()->json([
            'success' => true,
            'message' => 'Assessment created successfully.',
            'data' => $quiz,
        ], 201);
    }

    public function show(
        Request $request,
        AssessmentQuiz $assessment
    ): JsonResponse {
        $this->authorizeManage($assessment, $request);

        return response()->json([
            'success' => true,
            'data' => $assessment->load('questions.options'),
        ]);
    }

    public function update(
        UpdateAssessmentQuizRequest $request,
        AssessmentQuiz $assessment
    ): JsonResponse {
        $this->authorizeManage($assessment, $request);

        $quiz = $this->service->update(
            $assessment,
            $request->validated()
        );

        return response()->json([
            'success' => true,
            'message' => 'Assessment updated successfully.',
            'data' => $quiz,
        ]);
    }

    public function destroy(
        Request $request,
        AssessmentQuiz $assessment
    ): JsonResponse {
        $this->authorizeManage($assessment, $request);

        $this->service->delete($assessment);

        return response()->json([
            'success' => true,
            'message' => 'Assessment deleted successfully.',
        ]);
    }

    public function studentIndex(): JsonResponse
    {
        $assessments = AssessmentQuiz::query()
            ->select([
                'id',
                'title',
                'slug',
                'description',
                'mode',
                'duration_minutes',
                'attempts_allowed',
                'total_marks',
                'passing_marks',
                'created_at',
            ])
            ->where('status', 'published')
            ->withCount('questions')
            ->latest()
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $assessments,
        ]);
    }

    public function studentShow(
        AssessmentQuiz $assessment
    ): JsonResponse {
        abort_unless($assessment->status === 'published', 404);

        $assessment->loadCount('questions');

        $data = $assessment->only([
            'id',
            'title',
            'slug',
            'description',
            'mode',
            'duration_minutes',
            'attempts_allowed',
            'total_marks',
            'passing_marks',
        ]);

        $data['questions_count'] = $assessment->questions_count;

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    private function authorizeManage(
        AssessmentQuiz $assessment,
        Request $request
    ): void {
        if (!$this->service->staffCanManage(
            $assessment,
            $request->user()
        )) {
            throw new HttpException(404, 'Assessment not found.');
        }
    }
}