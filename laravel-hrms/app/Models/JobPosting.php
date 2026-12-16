<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobPosting extends Model
{
    protected $fillable = [
        'code',
        'title',
        'slug',
        'department',
        'location',
        'employment_type',
        'work_mode',
        'salary_range',
        'openings',
        'summary',
        'description',
        'requirements',
        'status',
        'use_default_workflow',
        'custom_workflow',
        'application_form_id',
        'closes_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'closes_at' => 'date',
            'openings' => 'integer',
            'use_default_workflow' => 'boolean',
            'custom_workflow' => 'array',
            'application_form_id' => 'integer',
        ];
    }

    public function applications(): HasMany
    {
        return $this->hasMany(JobApplication::class);
    }

    public function applicationForm(): BelongsTo
    {
        return $this->belongsTo(HrmsForm::class, 'application_form_id');
    }

    /**
     * Resolves the linked Job Application Form, falling back to the system default Job Application Form.
     */
    public function resolvedApplicationForm(): ?HrmsForm
    {
        if ($this->application_form_id) {
            $linked = $this->relationLoaded('applicationForm')
                ? $this->applicationForm
                : HrmsForm::find($this->application_form_id);
            if ($linked && $linked->status === 'active') {
                return $linked;
            }
        }

        return HrmsForm::where('slug', 'job-application')->first();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Resolves the effective application workflow stages for this job posting.
     *
     * @return array<int, array<string, mixed>>
     */
    public function resolvedWorkflow(): array
    {
        return \App\Services\WorkflowService::forJob($this);
    }

    public function usesCustomWorkflow(): bool
    {
        return ! $this->use_default_workflow && is_array($this->custom_workflow) && count($this->custom_workflow) >= 2;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active')
            ->where(function (Builder $q) {
                $q->whereNull('closes_at')->orWhereDate('closes_at', '>=', now());
            });
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
