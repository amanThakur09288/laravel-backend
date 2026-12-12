<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AssessmentQuiz extends Model
{
    protected $fillable = [
        'created_by',
        'title',
        'slug',
        'description',
        'mode',
        'duration_minutes',
        'attempts_allowed',
        'total_marks',
        'passing_marks',
        'shuffle_questions',
        'shuffle_options',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'duration_minutes' => 'integer',
            'attempts_allowed' => 'integer',
            'total_marks' => 'integer',
            'passing_marks' => 'integer',
            'shuffle_questions' => 'boolean',
            'shuffle_options' => 'boolean',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(AssessmentQuestion::class)
            ->orderBy('sort_order');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(AssessmentAttempt::class);
    }
}