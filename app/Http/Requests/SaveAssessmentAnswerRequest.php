<?php

namespace App\Http\Requests;

use App\Models\AssessmentAttempt;
use Illuminate\Foundation\Http\FormRequest;

class SaveAssessmentAnswerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $attempt = $this->route('attempt');

        return $attempt instanceof AssessmentAttempt
            && (int) $this->user()?->id === (int) $attempt->user_id;
    }

    public function rules(): array
    {
        return [
            'attempt_question_id' => [
                'required',
                'integer',
                'exists:assessment_attempt_questions,id',
            ],

            'selected_option_ids' => [
                'present',
                'array',
                'max:20',
            ],

            'selected_option_ids.*' => [
                'required',
                'integer',
                'distinct',
            ],
        ];
    }
}