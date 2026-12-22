<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreAssessmentQuizRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isStaff() ?? false;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],

            'mode' => ['required', 'in:practice,exam'],

            'duration_minutes' => [
                'nullable',
                'integer',
                'min:1',
                'max:1440',
            ],

            'attempts_allowed' => [
                'sometimes',
                'integer',
                'min:1',
                'max:100',
            ],

            'total_marks' => [
                'required',
                'integer',
                'min:1',
                'max:200000',
            ],

            'passing_marks' => [
                'sometimes',
                'integer',
                'min:0',
            ],

            'shuffle_questions' => ['sometimes', 'boolean'],
            'shuffle_options' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'in:draft,published,closed'],

            'questions' => [
                'required',
                'array',
                'min:1',
                'max:200',
            ],

            'questions.*.question_text' => [
                'required',
                'string',
                'max:5000',
            ],

            'questions.*.type' => [
                'required',
                'in:single_select,multi_select,true_false,image_select',
            ],

            'questions.*.marks' => [
                'required',
                'integer',
                'min:1',
                'max:1000',
            ],

            'questions.*.difficulty_level' => [
                'required',
                'in:Easy,Medium,High,Challenge',
            ],

            'questions.*.difficulty_score' => [
                'required',
                'integer',
                'min:1',
                'max:10',
            ],

            'questions.*.image' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],

            'questions.*.explanation' => [
                'nullable',
                'string',
                'max:5000',
            ],

            'questions.*.options' => [
                'required',
                'array',
                'min:2',
                'max:20',
            ],

            'questions.*.options.*.option_text' => [
                'required',
                'string',
                'max:1000',
            ],

            'questions.*.options.*.is_correct' => [
                'required',
                'boolean',
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $questions = $this->input('questions', []);

            $totalQuestionMarks = 0;

            $difficultyRanges = [
                'Easy' => [1, 2],
                'Medium' => [3, 5],
                'High' => [6, 8],
                'Challenge' => [9, 10],
            ];

            foreach ($questions as $index => $question) {
                $totalQuestionMarks += (int) ($question['marks'] ?? 0);

                $level = $question['difficulty_level'] ?? null;
                $score = (int) ($question['difficulty_score'] ?? 0);

                if (
                    isset($difficultyRanges[$level])
                    && (
                        $score < $difficultyRanges[$level][0]
                        || $score > $difficultyRanges[$level][1]
                    )
                ) {
                    $validator->errors()->add(
                        "questions.$index.difficulty_score",
                        "The difficulty score does not match the selected $level level."
                    );
                }

                if (
                    ($question['type'] ?? null) === 'image_select'
                    && !$this->hasFile("questions.$index.image")
                ) {
                    $validator->errors()->add(
                        "questions.$index.image",
                        'An image is required for an image-based question.'
                    );
                }

                $options = collect($question['options'] ?? []);

                $correctCount = $options->filter(
                    fn ($option) => filter_var(
                        $option['is_correct'] ?? false,
                        FILTER_VALIDATE_BOOLEAN
                    )
                )->count();

                $type = $question['type'] ?? null;

                if (
                    in_array($type, ['single_select', 'image_select'], true)
                    && $correctCount !== 1
                ) {
                    $validator->errors()->add(
                        "questions.$index.options",
                        'Single-choice questions require exactly one correct option.'
                    );
                }

                if (
                    $type === 'multi_select'
                    && (
                        $correctCount < 2
                        || $correctCount >= $options->count()
                    )
                ) {
                    $validator->errors()->add(
                        "questions.$index.options",
                        'Multiple-choice questions require at least two correct options and at least one incorrect option.'
                    );
                }

                if (
                    $type === 'true_false'
                    && (
                        $options->count() !== 2
                        || $correctCount !== 1
                    )
                ) {
                    $validator->errors()->add(
                        "questions.$index.options",
                        'True/false questions require exactly two options and exactly one correct option.'
                    );
                }

                $texts = $options->map(
                    fn ($option) => mb_strtolower(
                        trim((string) ($option['option_text'] ?? ''))
                    )
                );

                if ($texts->duplicates()->isNotEmpty()) {
                    $validator->errors()->add(
                        "questions.$index.options",
                        'Options within a question must be unique.'
                    );
                }
            }

            $assessmentTotal = (int) $this->input('total_marks', 0);

            if ($totalQuestionMarks !== $assessmentTotal) {
                $validator->errors()->add(
                    'total_marks',
                    "Total marks ($assessmentTotal) must equal the sum of question marks ($totalQuestionMarks)."
                );
            }

            if (
                (int) $this->input('passing_marks', 0)
                > $assessmentTotal
            ) {
                $validator->errors()->add(
                    'passing_marks',
                    'Passing marks cannot exceed the total marks.'
                );
            }
        });
    }
}
