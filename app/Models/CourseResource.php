<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourseResource extends Model
{
    protected $fillable = [
        'course_id',
        'course_section_id',
        'course_lesson_id',
        'resource_type',
        'title',
        'original_name',
        'storage_path',
        'mime_type',
        'file_size',
        'sort_order',
    ];

    protected $hidden = [
        'storage_path',
    ];

    protected $casts = [
        'file_size' => 'integer',
        'sort_order' => 'integer',
    ];

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id');
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(
            CourseSection::class,
            'course_section_id'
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
