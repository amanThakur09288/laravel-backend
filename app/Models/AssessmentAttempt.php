<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssessmentAttempt extends Model
{
    protected $fillable = [
        'assessment_quiz_id',
        'user_id',
        'started_at',
        'expires_at',
        'submitted_at',
        'status',
        'score',
        'correct_answers',
        'wrong_answers',
        'unanswered',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'expires_at' => 'datetime',
            'submitted_at' => 'datetime',
            'score' => 'decimal:2',
            'correct_answers' => 'integer',
            'wrong_answers' => 'integer',
            'unanswered' => 'integer',
        ];
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(AssessmentQuiz::class, 'assessment_quiz_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function questions(): HasMany
    {
        return $this->hasMany(AssessmentAttemptQuestion::class)
            ->orderBy('question_order');
    }
}