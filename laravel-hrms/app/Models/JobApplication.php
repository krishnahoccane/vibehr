<?php

namespace App\Models;

use App\Services\WorkflowService;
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

    /**
     * @return array<int, array<string, mixed>>
     */
    public function workflowStages(): array
    {
        return WorkflowService::forJob($this->jobPosting);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function pipelineStages(): array
    {
        return WorkflowService::pipelineStages($this->workflowStages());
    }

    /**
     * @return array<string, mixed>
     */
    public function statusMeta(): array
    {
        return WorkflowService::findStage($this->workflowStages(), (string) $this->status);
    }

    public function statusLabel(): string
    {
        return (string) ($this->statusMeta()['label'] ?? $this->status);
    }

    public function statusDescription(): string
    {
        return (string) ($this->statusMeta()['description'] ?? '');
    }

    public function stepIndex(): int
    {
        return WorkflowService::stepIndex($this->workflowStages(), (string) $this->status);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function allowedTransitions(): array
    {
        return WorkflowService::allowedTransitions($this->workflowStages(), (string) $this->status);
    }

    public function stageLabelFor(string $statusKey): string
    {
        return (string) (WorkflowService::findStage($this->workflowStages(), $statusKey)['label'] ?? $statusKey);
    }

    public static function generateTrackingCode(): string
    {
        do {
            $code = sprintf('APP-%s-%05d', now()->format('Y'), random_int(10000, 99999));
        } while (self::where('tracking_code', $code)->exists());

        return $code;
    }
}
