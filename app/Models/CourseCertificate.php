<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourseCertificate extends Model
{
    protected $fillable = [
        'enrollment_id',
        'user_id',
        'course_id',
        'certificate_number',
        'verification_token',
        'completion_date',
        'issue_date',
        'pdf_path',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'completion_date' => 'date',
            'issue_date' => 'date',
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(
            CourseEnrollment::class,
            'enrollment_id'
        );
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }
}
