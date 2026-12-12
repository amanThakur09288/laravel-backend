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

            'passing_marks' => [
                'sometimes',
                'integer',
                'min:0',
            ],

            'shuffle_questions' => ['sometimes', 'boolean'],
            'shuffle_options' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'in:draft,published,closed'],

            'questions' => ['required', 'array', 'min:1', 'max:200'],

            'questions.*.question_text' => [
                'required',
                'string',
                'max:5000',
            ],

            'questions.*.type' => [
                'required',
                'in:single_select,multi_select,true_false',
            ],

            'questions.*.marks' => [
                'required',
                'integer',
                'min:1',
                'max:1000',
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
            $totalMarks = 0;

            foreach ($this->input('questions', []) as $index => $question) {
                $totalMarks += (int) ($question['marks'] ?? 0);

                $options = collect($question['options'] ?? []);

                $correctCount = $options->filter(
                    fn ($option) => filter_var(
                        $option['is_correct'] ?? false,
                        FILTER_VALIDATE_BOOLEAN
                    )
                )->count();

                $type = $question['type'] ?? null;

                if ($type === 'single_select' && $correctCount !== 1) {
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

            if ((int) $this->input('passing_marks', 0) > $totalMarks) {
                $validator->errors()->add(
                    'passing_marks',
                    'Passing marks cannot exceed the total marks.'
                );
            }
        });
    }
}