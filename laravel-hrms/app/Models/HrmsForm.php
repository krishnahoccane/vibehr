<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HrmsForm extends Model
{
    protected $table = 'hrms_forms';

    protected $fillable = [
        'name',
        'slug',
        'category',
        'description',
        'status',
        'is_system',
        'fields_json',
        'submission_settings_json',
        'confirmations_json',
        'notifications_json',
        'workflow_settings_json',
        'incoming_webhooks_json',
        'dashboard_display_json',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
            'fields_json' => 'array',
            'submission_settings_json' => 'array',
            'confirmations_json' => 'array',
            'notifications_json' => 'array',
            'workflow_settings_json' => 'array',
            'incoming_webhooks_json' => 'array',
            'dashboard_display_json' => 'array',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(FormEntry::class, 'form_id');
    }

    public function fields(): array
    {
        return is_array($this->fields_json) ? $this->fields_json : [];
    }

    public function submissionSettings(): array
    {
        return array_merge([
            'require_auth' => false,
            'require_mobile_otp' => false,
            'allow_resubmission' => true,
            'max_entries' => null,
            'submit_button_label' => 'Submit Form',
            'save_partial_enabled' => false,
            'allow_query_prefill' => true,
        ], is_array($this->submission_settings_json) ? $this->submission_settings_json : []);
    }

    public function confirmations(): array
    {
        return is_array($this->confirmations_json) ? $this->confirmations_json : [];
    }

    public function notifications(): array
    {
        return is_array($this->notifications_json) ? $this->notifications_json : [];
    }

    public function workflowSettings(): array
    {
        return array_merge([
            'workflow_name' => $this->name . ' Workflow',
            'description' => 'Automated post-submission workflow.',
            'is_active' => true,
            'steps' => [],
        ], is_array($this->workflow_settings_json) ? $this->workflow_settings_json : []);
    }

    public function workflowSteps(): array
    {
        $wf = $this->workflowSettings();

        return is_array($wf['steps'] ?? null) ? $wf['steps'] : [];
    }

    public function incomingWebhooks(): array
    {
        return is_array($this->incoming_webhooks_json) ? $this->incoming_webhooks_json : [];
    }

    public function dashboardDisplay(): array
    {
        return array_merge([
            'show_submitter' => true,
            'show_last_updated' => true,
            'displayed_fields' => [],
        ], is_array($this->dashboard_display_json) ? $this->dashboard_display_json : []);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
