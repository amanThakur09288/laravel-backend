<?php

namespace App\Services;

use App\Models\AssessmentAttempt;
use App\Models\AssessmentAttemptQuestion;
use App\Models\AssessmentQuiz;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AssessmentQuizService
{
    public function visibleToStaff(User $user): Builder
    {
        $query = AssessmentQuiz::query()
            ->withCount('questions')
            ->latest();

        if (!$user->isAdmin()) {
            $query->where('created_by', $user->id);
        }

        return $query;
    }

    public function create(
        array $data,
        User $creator
    ): AssessmentQuiz {
        return DB::transaction(function () use ($data, $creator) {
            $quiz = AssessmentQuiz::create([
                'created_by' => $creator->id,
                'title' => trim($data['title']),
                'slug' => $this->uniqueSlug($data['title']),
                'description' => $data['description'] ?? null,
                'mode' => $data['mode'],
                'duration_minutes' => $data['duration_minutes'] ?? null,
                'attempts_allowed' => $data['attempts_allowed'] ?? 1,
                'total_marks' => $data['total_marks'],
                'passing_marks' => $data['passing_marks'] ?? 0,
                'shuffle_questions' => $data['shuffle_questions'] ?? false,
                'shuffle_options' => $data['shuffle_options'] ?? false,
                'status' => $data['status'] ?? 'draft',
            ]);

            $this->replaceQuestions($quiz, $data['questions']);

            return $quiz->load('questions.options');
        }, 3);
    }

    public function update(
        AssessmentQuiz $quiz,
        array $data
    ): AssessmentQuiz {
        $oldImagePaths = [];

        $updatedQuiz = DB::transaction(function () use (
            $quiz,
            $data,
            &$oldImagePaths
        ) {
            $quiz = AssessmentQuiz::query()
                ->lockForUpdate()
                ->findOrFail($quiz->id);

            // if ($quiz->attempts()->exists()) {
            //     throw new HttpException(409, 'This assessment cannot be edited after a student has started an attempt. Create a new assessment version instead.');
            // }

            if ($quiz->attempts()->exists()) {
                // Only status update is allowed after an attempt exists.
                if (
                    count(array_diff(array_keys($data), ['status'])) > 0
                    || !array_key_exists('status', $data)
                ) {
                    throw new HttpException(409, 'This assessment cannot be edited after a student has started an attempt. Only status can be changed.');
                }
                $quiz->update([
                    'status' => $data['status'],
                ]);

                return $quiz->fresh()->load('questions.options');
            }

            $oldImagePaths = $quiz->questions()
                ->whereNotNull('image_path')
                ->pluck('image_path')
                ->all();

            $title = trim($data['title']);

            $quiz->update([
                'title' => $title,
                'slug' => $quiz->title === $title
                    ? $quiz->slug
                    : $this->uniqueSlug($title, $quiz->id),
                'description' => $data['description'] ?? null,
                'mode' => $data['mode'],
                'duration_minutes' => $data['duration_minutes'] ?? null,
                'attempts_allowed' => $data['attempts_allowed']
                    ?? $quiz->attempts_allowed,
                'total_marks' => $data['total_marks'],
                'passing_marks' => $data['passing_marks'] ?? 0,
                'shuffle_questions' => $data['shuffle_questions'] ?? false,
                'shuffle_options' => $data['shuffle_options'] ?? false,
                'status' => $data['status'] ?? $quiz->status,
            ]);

            $quiz->questions()->delete();

            $this->replaceQuestions($quiz, $data['questions']);

            return $quiz->fresh()->load('questions.options');
        }, 3);

        // Delete replaced images only after the database transaction succeeds.
        if (!empty($oldImagePaths)) {
            Storage::disk('public')->delete($oldImagePaths);
        }

        return $updatedQuiz;
    }

    public function delete(AssessmentQuiz $quiz): void
    {
        DB::transaction(function () use ($quiz) {
            $quiz = AssessmentQuiz::query()
                ->lockForUpdate()
                ->findOrFail($quiz->id);

            if ($quiz->attempts()->exists()) {
                throw new HttpException(409, 'An assessment with student attempts cannot be deleted. You can close it instead.');
            }

            $quiz->delete();
        }, 3);
    }

    public function start(
        AssessmentQuiz $quiz,
        int $userId
    ): array {
        return DB::transaction(function () use ($quiz, $userId) {
            $quiz = AssessmentQuiz::query()
                ->with('questions.options')
                ->lockForUpdate()
                ->findOrFail($quiz->id);

            if ($quiz->status !== 'published') {
                throw new HttpException(409, 'This assessment is not available.');
            }

            if ($quiz->questions->isEmpty()) {
                throw new HttpException(409, 'This assessment has no questions.');
            }

            $active = AssessmentAttempt::query()
                ->where('assessment_quiz_id', $quiz->id)
                ->where('user_id', $userId)
                ->where('status', 'in_progress')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($active) {
                if (
                    $active->expires_at
                    && now()->greaterThanOrEqualTo($active->expires_at)
                ) {
                    $this->finalize($active, 'expired');
                } else {
                    return $this->attemptPayload(
                        $active->fresh(),
                        false
                    );
                }
            }

            $used = AssessmentAttempt::query()
                ->where('assessment_quiz_id', $quiz->id)
                ->where('user_id', $userId)
                ->whereIn('status', ['submitted', 'expired'])
                ->count();

            if ($used >= $quiz->attempts_allowed) {
                throw new HttpException(409, 'You have no attempts remaining for this assessment.');
            }

            $started = now();

            $attempt = AssessmentAttempt::create([
                'assessment_quiz_id' => $quiz->id,
                'user_id' => $userId,
                'started_at' => $started,
                'expires_at' => $quiz->duration_minutes
                    ? $started->copy()->addMinutes(
                        $quiz->duration_minutes
                    )
                    : null,
                'status' => 'in_progress',
            ]);

            $questions = $quiz->questions->values();

            if ($quiz->shuffle_questions) {
                $questions = $questions->shuffle()->values();
            }

            foreach ($questions as $index => $question) {
                $options = $question->options->values();

                if ($quiz->shuffle_options) {
                    $options = $options->shuffle()->values();
                }

                $snapshot = [
                    'question_text' => $question->question_text,
                    'type' => $question->type,
                    'marks' => $question->marks,
                    'difficulty_level' => $question->difficulty_level,
                    'difficulty_score' => $question->difficulty_score,
                    'image_path' => $question->image_path,
                    'image_url' => $question->image_url,
                    'explanation' => $question->explanation,

                    'options' => $options->map(
                        fn ($option) => [
                            'id' => $option->id,
                            'option_text' => $option->option_text,
                            'is_correct' => (bool) $option->is_correct,
                        ]
                    )->all(),
                ];

                AssessmentAttemptQuestion::create([
                    'assessment_attempt_id' => $attempt->id,
                    'assessment_question_id' => $question->id,
                    'question_order' => $index + 1,
                    'question_snapshot' => $snapshot,
                ]);
            }

            return $this->attemptPayload($attempt, false);
        }, 3);
    }

    public function show(
        AssessmentAttempt $attempt,
        int $userId
    ): array {
        $this->assertOwner($attempt, $userId);

        return DB::transaction(function () use ($attempt) {
            $attempt = AssessmentAttempt::query()
                ->lockForUpdate()
                ->findOrFail($attempt->id);

            $this->expireIfNeeded($attempt);

            return $this->attemptPayload(
                $attempt->fresh(),
                $attempt->status !== 'in_progress'
            );
        }, 3);
    }

    public function saveAnswer(
        AssessmentAttempt $attempt,
        int $userId,
        array $data
    ): array {
        $this->assertOwner($attempt, $userId);

        return DB::transaction(function () use ($attempt, $data) {
            $attempt = AssessmentAttempt::query()
                ->with('quiz')
                ->lockForUpdate()
                ->findOrFail($attempt->id);

            $this->expireIfNeeded($attempt);

            if ($attempt->status !== 'in_progress') {
                throw new HttpException(409, 'This assessment attempt is already finished.');
            }

            $attemptQuestion = AssessmentAttemptQuestion::query()
                ->where('assessment_attempt_id', $attempt->id)
                ->lockForUpdate()
                ->findOrFail($data['attempt_question_id']);

            $snapshot = $attemptQuestion->question_snapshot;

            $allowed = collect($snapshot['options'])
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $selected = collect($data['selected_option_ids'])
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();

            if (array_diff($selected, $allowed)) {
                throw new HttpException(422, 'One or more selected options do not belong to this question.');
            }

            if (
                $snapshot['type'] !== 'multi_select'
                && count($selected) > 1
            ) {
                throw new HttpException(422, 'Select only one option for this question.');
            }

            $correct = collect($snapshot['options'])
                ->where('is_correct', true)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->sort()
                ->values()
                ->all();

            $selectedSorted = collect($selected)
                ->sort()
                ->values()
                ->all();

            $isCorrect = $selected !== []
                && $selectedSorted === $correct;

            $attemptQuestion->update([
                'selected_option_ids' => $selected,
                'is_correct' => $selected === []
                    ? null
                    : $isCorrect,
                'marks_awarded' => $isCorrect
                    ? (int) $snapshot['marks']
                    : 0,
                'answered_at' => $selected === []
                    ? null
                    : now(),
            ]);

            return [
                'attempt_question_id' => $attemptQuestion->id,
                'saved' => true,
            ];
        }, 3);
    }

    public function submit(
        AssessmentAttempt $attempt,
        int $userId
    ): array {
        $this->assertOwner($attempt, $userId);

        return DB::transaction(function () use ($attempt) {
            $attempt = AssessmentAttempt::query()
                ->with('quiz')
                ->lockForUpdate()
                ->findOrFail($attempt->id);

            if ($attempt->status === 'in_progress') {
                $expired = $attempt->expires_at
                    && now()->greaterThanOrEqualTo(
                        $attempt->expires_at
                    );

                $this->finalize(
                    $attempt,
                    $expired ? 'expired' : 'submitted'
                );
            }

            return $this->resultPayload($attempt->fresh());
        }, 3);
    }

    public function result(
        AssessmentAttempt $attempt,
        int $userId
    ): array {
        $this->assertOwner($attempt, $userId);

        $attempt->refresh();

        if ($attempt->status === 'in_progress') {
            throw new HttpException(409, 'Submit the assessment before viewing the result.');
        }

        return $this->resultPayload($attempt);
    }

    public function staffCanManage(
        AssessmentQuiz $quiz,
        User $user
    ): bool {
        return $user->isAdmin()
            || (int) $quiz->created_by === (int) $user->id;
    }

    private function replaceQuestions(
        AssessmentQuiz $quiz,
        array $questions
    ): void {
        foreach ($questions as $index => $questionData) {
            $imagePath = null;

            if (!empty($questionData['image'])) {
                $imagePath = $questionData['image']
                    ->store('assessment-questions', 'public');
            }

            $question = $quiz->questions()->create([
                'question_text' => trim(
                    $questionData['question_text']
                ),
                'type' => $questionData['type'],
                'marks' => $questionData['marks'],
                'difficulty_level' => $questionData['difficulty_level'],
                'difficulty_score' => $questionData['difficulty_score'],
                'image_path' => $imagePath,
                'explanation' => $questionData['explanation'] ?? null,
                'sort_order' => $index + 1,
            ]);

            foreach ($questionData['options'] as $optionIndex => $option) {
                $question->options()->create([
                    'option_text' => trim($option['option_text']),
                    'is_correct' => (bool) $option['is_correct'],
                    'sort_order' => $optionIndex + 1,
                ]);
            }
        }
    }

    private function uniqueSlug(
        string $title,
        ?int $ignoreId = null
    ): string {
        $base = Str::slug($title) ?: 'assessment';
        $slug = $base;
        $counter = 2;

        while (
            AssessmentQuiz::query()
                ->where('slug', $slug)
                ->when(
                    $ignoreId,
                    fn ($query) => $query->where('id', '!=', $ignoreId)
                )
                ->exists()
        ) {
            $slug = $base.'-'.$counter++;
        }

        return $slug;
    }

    private function assertOwner(
        AssessmentAttempt $attempt,
        int $userId
    ): void {
        if ((int) $attempt->user_id !== $userId) {
            throw new HttpException(404, 'Assessment attempt not found.');
        }
    }

    private function expireIfNeeded(
        AssessmentAttempt $attempt
    ): void {
        if (
            $attempt->status === 'in_progress'
            && $attempt->expires_at
            && now()->greaterThanOrEqualTo($attempt->expires_at)
        ) {
            $this->finalize($attempt, 'expired');
        }
    }

    private function finalize(
        AssessmentAttempt $attempt,
        string $status
    ): void {
        $attempt->loadMissing('questions');

        $correct = 0;
        $wrong = 0;
        $unanswered = 0;
        $score = 0;

        foreach ($attempt->questions as $question) {
            if (empty($question->selected_option_ids)) {
                ++$unanswered;
                continue;
            }

            if ($question->is_correct) {
                ++$correct;
                $score += (float) $question->marks_awarded;
            } else {
                ++$wrong;
            }
        }

        $attempt->update([
            'status' => $status,
            'submitted_at' => now(),
            'score' => $score,
            'correct_answers' => $correct,
            'wrong_answers' => $wrong,
            'unanswered' => $unanswered,
        ]);
    }

    private function attemptPayload(
        AssessmentAttempt $attempt,
        bool $finished
    ): array {
        $attempt->loadMissing('quiz', 'questions');

        return [
            'id' => $attempt->id,

            'assessment' => [
                'id' => $attempt->quiz->id,
                'title' => $attempt->quiz->title,
                'mode' => $attempt->quiz->mode,
                'duration_minutes' => $attempt->quiz->duration_minutes,
            ],

            'status' => $attempt->status,
            'started_at' => $attempt->started_at,
            'expires_at' => $attempt->expires_at,

            'questions' => $attempt->questions->map(
                function ($row) use ($finished) {
                    $snapshot = $row->question_snapshot;

                    $question = [
                        'attempt_question_id' => $row->id,
                        'question_order' => $row->question_order,
                        'question_text' => $snapshot['question_text'],
                        'type' => $snapshot['type'],
                        'marks' => $snapshot['marks'],

                        'difficulty_level' => $snapshot['difficulty_level'] ?? 'Easy',
                        'difficulty_score' => $snapshot['difficulty_score'] ?? 1,
                        'image_url' => $snapshot['image_url'] ?? null,

                        // Never send is_correct in the question payload.
                        'options' => collect($snapshot['options'])
                            ->map(fn ($option) => [
                                'id' => $option['id'],
                                'option_text' => $option['option_text'],
                            ])
                            ->values(),

                        'selected_option_ids' => $row->selected_option_ids ?? [],
                    ];

                    if ($finished) {
                        $question['feedback'] = [
                            'is_correct' => (bool) $row->is_correct,
                            'correct_option_ids' => collect($snapshot['options'])
                                ->where('is_correct', true)
                                ->pluck('id')
                                ->values(),
                            'explanation' => $snapshot['explanation'],
                        ];
                    }

                    return $question;
                }
            )->values(),
        ];
    }

    private function resultPayload(
        AssessmentAttempt $attempt
    ): array {
        $attempt->loadMissing('quiz', 'questions');

        return [
            'id' => $attempt->id,
            'assessment_title' => $attempt->quiz->title,
            'mode' => $attempt->quiz->mode,
            'status' => $attempt->status,
            'score' => (float) $attempt->score,
            'total_marks' => (int) $attempt->quiz->total_marks,
            'passing_marks' => (int) $attempt->quiz->passing_marks,

            'passed' => (float) $attempt->score
                >= (int) $attempt->quiz->passing_marks,

            'correct_answers' => $attempt->correct_answers,
            'wrong_answers' => $attempt->wrong_answers,
            'unanswered' => $attempt->unanswered,

            'questions' => $this->attemptPayload(
                $attempt,
                true
            )['questions'],
        ];
    }
}
