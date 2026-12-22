<?php

namespace App\Http\Requests;

use App\Models\AssessmentQuiz;

class UpdateAssessmentQuizRequest extends StoreAssessmentQuizRequest
{
    public function rules(): array
    {
        /** @var AssessmentQuiz|null $assessment */
        $assessment = $this->route('assessment');

        if ($assessment && $assessment->attempts()->exists()) {
            return [
                'status' => ['required', 'string', 'in:draft,published,closed'],
            ];
        }

        return parent::rules();
    }
}
