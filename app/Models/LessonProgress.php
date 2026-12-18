<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LessonProgress extends Model
{
    protected $fillable = [
        'enrollment_id',
        'course_lesson_id',
        'watched_seconds',
        'last_position_seconds',
        'progress_percent',
        'is_completed',
        'last_watched_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'watched_seconds' => 'integer',
            'last_position_seconds' => 'integer',
            'progress_percent' => 'integer',
            'is_completed' => 'boolean',
            'last_watched_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(
            CourseEnrollment::class,
            'enrollment_id'
        );
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(
            CourseLesson::class,
            'course_lesson_id'
        );
    }
}
