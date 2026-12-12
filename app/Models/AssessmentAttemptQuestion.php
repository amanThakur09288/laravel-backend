<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AssessmentAttemptQuestion extends Model
{
    protected $fillable = [
        'assessment_attempt_id',
        'assessment_question_id',
        'question_order',
        'question_snapshot',
        'selected_option_ids',
        'is_correct',
        'marks_awarded',
        'answered_at',
    ];

    protected function casts(): array
    {
        return [
            'question_snapshot' => 'array',
            'selected_option_ids' => 'array',
            'is_correct' => 'boolean',
            'marks_awarded' => 'decimal:2',
            'answered_at' => 'datetime',
        ];
    }

    public function attempt(): BelongsTo
    {
        return $this->belongsTo(
            AssessmentAttempt::class,
            'assessment_attempt_id'
        );
    }
}