<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SaveAssessmentAnswerRequest;
use App\Models\AssessmentAttempt;
use App\Models\AssessmentQuiz;
use App\Services\AssessmentQuizService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AssessmentAttemptController extends Controller
{
    public function __construct(
        private readonly AssessmentQuizService $service
    ) {
    }

    public function store(
        Request $request,
        AssessmentQuiz $assessment
    ): JsonResponse {
        $data = $this->service->start(
            $assessment,
            (int) $request->user()->id
        );

        return response()->json([
            'success' => true,
            'message' => 'Assessment attempt started.',
            'data' => $data,
        ], 201);
    }

    public function show(
        Request $request,
        AssessmentAttempt $attempt
    ): JsonResponse {
        return response()->json([
            'success' => true,
            'data' => $this->service->show(
                $attempt,
                (int) $request->user()->id
            ),
        ]);
    }

    public function saveAnswer(
        SaveAssessmentAnswerRequest $request,
        AssessmentAttempt $attempt
    ): JsonResponse {
        $data = $this->service->saveAnswer(
            $attempt,
            (int) $request->user()->id,
            $request->validated()
        );

        return response()->json([
            'success' => true,
            'message' => 'Answer saved.',
            'data' => $data,
        ]);
    }

    public function submit(
        Request $request,
        AssessmentAttempt $attempt
    ): JsonResponse {
        return response()->json([
            'success' => true,
            'message' => 'Assessment submitted.',
            'data' => $this->service->submit(
                $attempt,
                (int) $request->user()->id
            ),
        ]);
    }

    public function result(
        Request $request,
        AssessmentAttempt $attempt
    ): JsonResponse {
        return response()->json([
            'success' => true,
            'data' => $this->service->result(
                $attempt,
                (int) $request->user()->id
            ),
        ]);
    }
}