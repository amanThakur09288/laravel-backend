<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Course extends Model
{
    public const PUBLISHED_STATUS = 'Active';

    protected $fillable = [
        'course_name',
        'slug',
        'category',
        'level',
        'short_description',
        'course_description',
        'duration',
        'total_hours',
        'learning_outcomes',
        'curriculum',
        'prerequisites',
        'who_should_join',
        'course_features',
        'faqs',
        'status',
    ];

    protected $casts = [
        'total_hours' => 'integer',
        'learning_outcomes' => 'array',
        'curriculum' => 'array',
        'prerequisites' => 'array',
        'who_should_join' => 'array',
        'course_features' => 'array',
        'faqs' => 'array',
    ];

    public function scopePublished(Builder $query): Builder
    {
        return $query->where(
            'status',
            self::PUBLISHED_STATUS
        );
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(CourseSection::class)
            ->orderBy('sort_order');
    }

    public function quizzes(): HasMany
    {
        return $this->hasMany(Quiz::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(CourseEnrollment::class, 'course_id');
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(CourseCertificate::class, 'course_id');
    }

    public function resources(): HasMany
    {
        return $this->hasMany(CourseResource::class, 'course_id')
            ->orderBy('sort_order');
    }
}
