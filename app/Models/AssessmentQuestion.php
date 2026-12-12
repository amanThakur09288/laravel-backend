<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssessmentQuestion extends Model
{
    protected $fillable = [
        'assessment_quiz_id',
        'question_text',
        'type',
        'marks',
        'explanation',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'marks' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(AssessmentQuiz::class, 'assessment_quiz_id');
    }

    public function options(): HasMany
    {
        return $this->hasMany(AssessmentOption::class)
            ->orderBy('sort_order');
    }
}