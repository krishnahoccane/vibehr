<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FormEntry extends Model
{
    protected $fillable = [
        'entry_code',
        'form_id',
        'job_posting_id',
        'job_application_id',
        'parent_entry_id',
        'submitter_user_id',
        'submitter_name',
        'submitter_email',
        'data_json',
        'workflow_status',
        'current_step_id',
        'current_step_name',
        'current_step_type',
        'assigned_role_slugs_json',
        'assigned_user_ids_json',
        'step_started_at',
        'step_due_at',
        'step_expires_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'data_json' => 'array',
            'assigned_role_slugs_json' => 'array',
            'assigned_user_ids_json' => 'array',
            'step_started_at' => 'datetime',
            'step_due_at' => 'datetime',
            'step_expires_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public static function generateCode(): string
    {
        do {
            $code = 'WF-' . now()->format('Y') . '-' . str_pad((string) random_int(10000, 99999), 5, '0', STR_PAD_LEFT);
        } while (self::where('entry_code', $code)->exists());

        return $code;
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(HrmsForm::class, 'form_id');
    }

    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class, 'job_posting_id');
    }

    public function jobApplication(): BelongsTo
    {
        return $this->belongsTo(JobApplication::class, 'job_application_id');
    }

    public function parentEntry(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_entry_id');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitter_user_id');
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(WorkflowActivityLog::class, 'form_entry_id')->orderByDesc('created_at')->orderByDesc('id');
    }

    public function currentStepConfig(): ?array
    {
        if (! $this->current_step_id || ! $this->form) {
            return null;
        }

        foreach ($this->form->workflowSteps() as $step) {
            if (($step['id'] ?? '') === $this->current_step_id) {
                return $step;
            }
        }

        return null;
    }

    public function isAssignedTo(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->role?->slug === 'super-admin') {
            return true;
        }

        $userIds = array_map('intval', is_array($this->assigned_user_ids_json) ? $this->assigned_user_ids_json : []);
        if (in_array((int) $user->id, $userIds, true)) {
            return true;
        }

        $roleSlugs = is_array($this->assigned_role_slugs_json) ? $this->assigned_role_slugs_json : [];
        if ($user->role && in_array($user->role->slug, $roleSlugs, true)) {
            return true;
        }

        return empty($userIds) && empty($roleSlugs);
    }

    public function statusLabel(): string
    {
        return match ($this->workflow_status) {
            'in_progress' => 'In Progress',
            'pending_approval' => 'Pending Approval',
            'pending_input' => 'Pending User Input',
            'waiting_form' => 'Waiting on Linked Form',
            'waiting_webhook' => 'Waiting on Incoming Webhook',
            'approved' => 'Approved',
            'rejected' => 'Rejected',
            'expired' => 'Expired',
            'completed' => 'Completed',
            default => ucwords(str_replace('_', ' ', (string) $this->workflow_status)),
        };
    }

    public function statusTone(): string
    {
        return match ($this->workflow_status) {
            'approved', 'completed' => 'emerald',
            'rejected', 'expired' => 'red',
            'pending_approval', 'pending_input', 'waiting_form', 'waiting_webhook' => 'amber',
            default => 'blue',
        };
    }
}
