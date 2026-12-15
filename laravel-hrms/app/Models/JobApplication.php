<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobApplication extends Model
{
    protected $fillable = [
        'tracking_code',
        'job_posting_id',
        'full_name',
        'email',
        'mobile_number',
        'mobile_verified',
        'firebase_uid',
        'mobile_verified_at',
        'experience_years',
        'current_company',
        'expected_salary',
        'portfolio_url',
        'resume_path',
        'cover_letter',
        'status',
        'interview_at',
        'interview_location',
        'assigned_to',
    ];

    protected function casts(): array
    {
        return [
            'status' => ApplicationStatus::class,
            'mobile_verified' => 'boolean',
            'mobile_verified_at' => 'datetime',
            'interview_at' => 'datetime',
            'experience_years' => 'integer',
        ];
    }

    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(ApplicationStatusHistory::class)->orderByDesc('created_at');
    }

    public static function generateTrackingCode(): string
    {
        do {
            $code = sprintf('APP-%s-%05d', now()->format('Y'), random_int(10000, 99999));
        } while (self::where('tracking_code', $code)->exists());

        return $code;
    }
}
