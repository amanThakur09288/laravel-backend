<?php

namespace Tests\Feature;

use App\Models\AssessmentQuiz;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssessmentQuizTest extends TestCase
{
    use RefreshDatabase;

    private function makeAssessment(
        User $creator,
        string $mode = 'practice',
        int $attempts = 1
    ): AssessmentQuiz {
        $quiz = AssessmentQuiz::create([
            'created_by' => $creator->id,
            'title' => 'Assessment '.uniqid(),
            'slug' => 'assessment-'.uniqid(),
            'mode' => $mode,
            'duration_minutes' => 30,
            'attempts_allowed' => $attempts,
            'total_marks' => 2,
            'passing_marks' => 1,
            'status' => 'published',
        ]);

        $question = $quiz->questions()->create([
            'question_text' => 'Which option is correct?',
            'type' => 'single_select',
            'marks' => 2,
            'explanation' => 'The first option is correct.',
            'sort_order' => 1,
        ]);

        $question->options()->createMany([
            [
                'option_text' => 'Correct option',
                'is_correct' => true,
                'sort_order' => 1,
            ],
            [
                'option_text' => 'Wrong option',
                'is_correct' => false,
                'sort_order' => 2,
            ],
        ]);

        return $quiz;
    }

    public function testAssessmentRoutesRequireStudentAuthentication(): void
    {
        $this->getJson('/api/student/assessments')
            ->assertUnauthorized();
    }

    // public function test_practice_mode_returns_immediate_feedback(): void
    // {
    //     $teacher = User::factory()->create([
    //         'role' => 'teacher',
    //     ]);

    //     $student = User::factory()->create([
    //         'role' => 'user',
    //     ]);

    //     $quiz = $this->makeAssessment($teacher, 'practice');

    //     $this->actingAs($student, 'sanctum');

    //     $started = $this->postJson(
    //         "/api/student/assessments/{$quiz->id}/attempts"
    //     )->assertCreated();

    //     $question = $started->json('data.questions.0');

    //     $this->assertArrayNotHasKey(
    //         'is_correct',
    //         $question['options'][0]
    //     );

    //     $response = $this->putJson(
    //         "/api/student/assessment-attempts/{$started->json('data.id')}/answer",
    //         [
    //             'attempt_question_id' => $question['attempt_question_id'],
    //             'selected_option_ids' => [
    //                 $question['options'][1]['id'],
    //             ],
    //         ]
    //     )->assertOk();

    //     $this->assertFalse(
    //         $response->json('data.feedback.is_correct')
    //     );

    //     $this->assertNotEmpty(
    //         $response->json('data.feedback.correct_option_ids')
    //     );

    //     $this->assertSame(
    //         'The first option is correct.',
    //         $response->json('data.feedback.explanation')
    //     );
    // }

    public function testPracticeModeDoesNotRevealAnswersBeforeSubmission(): void
    {
        $teacher = User::factory()->create(['role' => 'teacher']);
        $student = User::factory()->create(['role' => 'user']);
        $quiz = $this->makeAssessment($teacher, 'practice');

        $this->actingAs($student, 'sanctum');

        $started = $this->postJson(
            "/api/student/assessments/{$quiz->id}/attempts"
        )->assertCreated();

        $attemptId = $started->json('data.id');
        $question = $started->json('data.questions.0');

        // Correctness must not appear in the initial question response.
        $this->assertArrayNotHasKey('feedback', $question);

        foreach ($question['options'] as $option) {
            $this->assertArrayNotHasKey('is_correct', $option);
        }

        // Save an answer.
        $saved = $this->putJson(
            "/api/student/assessment-attempts/{$attemptId}/answer",
            [
                'attempt_question_id' => $question['attempt_question_id'],
                'selected_option_ids' => [$question['options'][1]['id']],
            ]
        )->assertOk();

        // No correct answer or feedback before submission.
        $this->assertArrayNotHasKey('feedback', $saved->json('data'));

        $this->getJson("/api/student/assessment-attempts/{$attemptId}")
            ->assertOk()
            ->assertJsonMissingPath('data.questions.0.feedback');

        // Feedback is available after submission.
        $result = $this->postJson(
            "/api/student/assessment-attempts/{$attemptId}/submit"
        )->assertOk();

        $this->assertNotEmpty(
            $result->json('data.questions.0.feedback.correct_option_ids')
        );
    }

    public function testExamModeHidesAnswersUntilSubmission(): void
    {
        $teacher = User::factory()->create([
            'role' => 'teacher',
        ]);

        $student = User::factory()->create([
            'role' => 'user',
        ]);

        $quiz = $this->makeAssessment($teacher, 'exam');

        $this->actingAs($student, 'sanctum');

        $started = $this->postJson(
            "/api/student/assessments/{$quiz->id}/attempts"
        )->assertCreated();

        $question = $started->json('data.questions.0');

        $saved = $this->putJson(
            "/api/student/assessment-attempts/{$started->json('data.id')}/answer",
            [
                'attempt_question_id' => $question['attempt_question_id'],
                'selected_option_ids' => [
                    $question['options'][0]['id'],
                ],
            ]
        )->assertOk();

        $this->assertArrayNotHasKey(
            'feedback',
            $saved->json('data')
        );

        $this->getJson(
            "/api/student/assessment-attempts/{$started->json('data.id')}"
        )
            ->assertOk()
            ->assertJsonMissingPath('data.questions.0.feedback');

        $this->postJson(
            "/api/student/assessment-attempts/{$started->json('data.id')}/submit"
        )
            ->assertOk()
            ->assertJsonPath('data.score', 2);

        $this->getJson(
            "/api/student/assessment-attempts/{$started->json('data.id')}/result"
        )
            ->assertOk()
            ->assertJsonPath(
                'data.questions.0.feedback.is_correct',
                true
            );
    }

    public function testStudentCannotViewAnotherStudentsAttempt(): void
    {
        $teacher = User::factory()->create([
            'role' => 'teacher',
        ]);

        $student = User::factory()->create([
            'role' => 'user',
        ]);

        $otherStudent = User::factory()->create([
            'role' => 'user',
        ]);

        $quiz = $this->makeAssessment($teacher);

        $this->actingAs($student, 'sanctum');

        $attempt = $this->postJson(
            "/api/student/assessments/{$quiz->id}/attempts"
        )->json('data.id');

        $this->actingAs($otherStudent, 'sanctum')
            ->getJson(
                "/api/student/assessment-attempts/{$attempt}"
            )
            ->assertNotFound();
    }

    public function testAttemptLimitIsEnforced(): void
    {
        $teacher = User::factory()->create([
            'role' => 'teacher',
        ]);

        $student = User::factory()->create([
            'role' => 'user',
        ]);

        $quiz = $this->makeAssessment($teacher, 'exam', 1);

        $this->actingAs($student, 'sanctum');

        $attempt = $this->postJson(
            "/api/student/assessments/{$quiz->id}/attempts"
        )
            ->assertCreated()
            ->json('data.id');

        $this->postJson(
            "/api/student/assessment-attempts/{$attempt}/submit"
        )->assertOk();

        $this->postJson(
            "/api/student/assessments/{$quiz->id}/attempts"
        )->assertStatus(409);
    }
}
