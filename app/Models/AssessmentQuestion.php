<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class AssessmentQuestion extends Model
{
    protected $fillable = [
        'assessment_quiz_id',
        'question_text',
        'type',
        'marks',
        'difficulty_level',
        'difficulty_score',
        'image_path',
        'explanation',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'marks' => 'integer',
            'difficulty_score' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function quiz(): BelongsTo
    {
        return $this->belongsTo(
            AssessmentQuiz::class,
            'assessment_quiz_id'
        );
    }

    public function options(): HasMany
    {
        return $this->hasMany(AssessmentOption::class)
            ->orderBy('sort_order');
    }

    public function getImageUrlAttribute(): ?string
    {
        return $this->image_path
            ? Storage::disk('public')->url($this->image_path)
            : null;
    }
}
