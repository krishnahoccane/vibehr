<?php

namespace App\Services;

use App\Models\FormEntry;
use App\Models\HrmsForm;
use App\Models\JobApplication;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Models\WorkflowActivityLog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class FormWorkflowEngine
{
    private static bool $bootstrapped = false;

    public const SAFE_UPLOAD_EXTENSIONS = [
        'pdf', 'doc', 'docx', 'txt', 'rtf', 'csv', 'xls', 'xlsx', 'png', 'jpg', 'jpeg', 'webp', 'zip',
    ];

    public const DEFAULT_UPLOAD_EXTENSIONS = [
        'pdf', 'doc', 'docx', 'png', 'jpg', 'jpeg', 'webp', 'csv', 'xlsx', 'txt',
    ];

    public const STEP_TYPES = [
        'approval' => 'Approval',
        'user_input' => 'User Input',
        'notification' => 'Notification',
        'outgoing_webhook' => 'Outgoing Webhook',
        'incoming_webhook' => 'Incoming Webhook (Wait & Resume)',
        'form_submission' => 'Form Submission (Connector)',
        'update_status' => 'Update Entry / App Status',
        'create_user' => 'User Registration (Create Staff)',
        'update_user' => 'Update User Profile',
        'custom_action' => 'Custom Business Action',
    ];

    public const HIGHLIGHTS = [
        'none' => 'No Highlight',
        'blue' => 'Blue (Review)',
        'emerald' => 'Emerald (Success)',
        'amber' => 'Amber (Attention)',
        'rose' => 'Rose (Critical)',
        'violet' => 'Violet (Integration)',
        'slate' => 'Slate (Neutral)',
    ];

    public const CONDITION_OPERATORS = [
        'is' => 'is equal to',
        'is_not' => 'is not equal to',
        'contains' => 'contains',
        'not_contains' => 'does not contain',
        'greater_than' => 'is greater than',
        'less_than' => 'is less than',
        'not_empty' => 'is not empty',
        'empty' => 'is empty',
    ];

    /**
     * Auto-provisions tables, RBAC permissions, and default HRMS forms on zero-CLI Git pulls.
     */
    public static function ensureSchemaAndDefaults(): void
    {
        if (self::$bootstrapped) {
            return;
        }
        self::$bootstrapped = true;

        try {
            if (! Schema::hasTable('hrms_forms')) {
                Schema::create('hrms_forms', function (Blueprint $table) {
                    $table->id();
                    $table->string('name', 160);
                    $table->string('slug', 160)->unique();
                    $table->string('category', 50)->default('custom');
                    $table->text('description')->nullable();
                    $table->string('status', 20)->default('active');
                    $table->boolean('is_system')->default(false);
                    $table->json('fields_json')->nullable();
                    $table->json('submission_settings_json')->nullable();
                    $table->json('confirmations_json')->nullable();
                    $table->json('notifications_json')->nullable();
                    $table->json('workflow_settings_json')->nullable();
                    $table->json('incoming_webhooks_json')->nullable();
                    $table->json('dashboard_display_json')->nullable();
                    $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                    $table->timestamps();
                });
            } elseif (! Schema::hasColumn('hrms_forms', 'incoming_webhooks_json')) {
                Schema::table('hrms_forms', function (Blueprint $table) {
                    $table->json('incoming_webhooks_json')->nullable()->after('workflow_settings_json');
                });
            }

            if (! Schema::hasTable('form_entries')) {
                Schema::create('form_entries', function (Blueprint $table) {
                    $table->id();
                    $table->string('entry_code', 40)->unique();
                    $table->foreignId('form_id')->constrained('hrms_forms')->cascadeOnDelete();
                    $table->foreignId('job_posting_id')->nullable()->constrained('job_postings')->nullOnDelete();
                    $table->foreignId('job_application_id')->nullable()->constrained('job_applications')->nullOnDelete();
                    $table->unsignedBigInteger('parent_entry_id')->nullable()->index();
                    $table->foreignId('submitter_user_id')->nullable()->constrained('users')->nullOnDelete();
                    $table->string('submitter_name', 160)->nullable();
                    $table->string('submitter_email', 180)->nullable();
                    $table->json('data_json')->nullable();
                    $table->string('workflow_status', 40)->default('in_progress')->index();
                    $table->string('current_step_id', 80)->nullable();
                    $table->string('current_step_name', 160)->nullable();
                    $table->string('current_step_type', 40)->nullable();
                    $table->json('assigned_role_slugs_json')->nullable();
                    $table->json('assigned_user_ids_json')->nullable();
                    $table->timestamp('step_started_at')->nullable();
                    $table->timestamp('step_due_at')->nullable();
                    $table->timestamp('step_expires_at')->nullable();
                    $table->timestamp('completed_at')->nullable();
                    $table->timestamps();
                });
            }

            if (! Schema::hasTable('workflow_activity_logs')) {
                Schema::create('workflow_activity_logs', function (Blueprint $table) {
                    $table->id();
                    $table->foreignId('form_entry_id')->constrained('form_entries')->cascadeOnDelete();
                    $table->string('step_id', 80)->nullable();
                    $table->string('step_name', 160)->nullable();
                    $table->string('step_type', 40)->nullable();
                    $table->string('event_type', 60)->index();
                    $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
                    $table->string('actor_name', 160)->default('Workflow Engine');
                    $table->string('status', 20)->default('info');
                    $table->text('notes')->nullable();
                    $table->json('meta_json')->nullable();
                    $table->timestamps();
                });
            }

            self::ensurePermissions();
            self::ensureDefaultForms();
            self::migrateJobApplicationFormFieldsOnce();
        } catch (Throwable) {
            // Safe fallback before installer completes DB connection.
        }
    }

    private static function ensurePermissions(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }

        $newPerms = [
            ['module' => 'forms', 'name' => 'View Forms & Entries', 'slug' => 'forms.view', 'description' => 'Access HRMS forms, confirmations, notifications, and submissions'],
            ['module' => 'forms', 'name' => 'Manage Forms & Workflow Rules', 'slug' => 'forms.manage', 'description' => 'Create/edit forms, confirmations, notifications, and workflow steps'],
            ['module' => 'workflows', 'name' => 'Workflow Inbox & Tasks', 'slug' => 'workflows.inbox', 'description' => 'Act on assigned approval, user input, and form submission steps'],
            ['module' => 'workflows', 'name' => 'Workflow Status & Activity', 'slug' => 'workflows.status', 'description' => 'Monitor workflow entries, status tables, and activity logs'],
            ['module' => 'workflows', 'name' => 'Workflow Reports & Analytics', 'slug' => 'workflows.reports', 'description' => 'View workflow turnaround metrics and approval performance reports'],
        ];

        $ids = [];
        foreach ($newPerms as $item) {
            $perm = Permission::firstOrCreate(['slug' => $item['slug']], $item);
            $ids[] = $perm->id;
        }

        foreach (['super-admin', 'hr-manager'] as $slug) {
            $role = Role::where('slug', $slug)->first();
            if ($role) {
                $role->permissions()->syncWithoutDetaching($ids);
            }
        }
    }

    private static function ensureDefaultForms(): void
    {
        if (HrmsForm::count() > 0) {
            return;
        }

        $companyName = Setting::getValue('company_name', config('app.name', 'Company HRMS'));
        $hrEmail = Setting::getValue('company_email', config('mail.from.address', 'hr@example.com')) ?: 'hr@example.com';

        // 1. Job Application Post-Submission Workflow Form (auto-triggered on every Career Portal submission)
        HrmsForm::create([
            'name' => 'Job Application Form',
            'slug' => 'job-application',
            'category' => 'recruitment',
            'description' => 'Controls post-submission confirmations, instant email notifications, and automated multi-step hiring workflows for public job applications.',
            'status' => 'active',
            'is_system' => true,
            'fields_json' => [
                ['key' => 'full_name', 'label' => 'Full Name', 'type' => 'text', 'required' => true, 'hidden' => false, 'allow_prefill' => true, 'param_name' => '', 'options' => '', 'default_value' => ''],
                ['key' => 'email', 'label' => 'Email Address', 'type' => 'email', 'required' => true, 'hidden' => false, 'allow_prefill' => true, 'param_name' => '', 'options' => '', 'default_value' => ''],
                ['key' => 'mobile_number', 'label' => 'Mobile Number', 'type' => 'phone', 'required' => true, 'hidden' => false, 'allow_prefill' => true, 'param_name' => '', 'options' => '', 'default_value' => ''],
                ['key' => 'resume', 'label' => 'Resume / CV', 'type' => 'file', 'required' => true, 'hidden' => false, 'allow_prefill' => false, 'param_name' => '', 'options' => 'pdf,doc,docx', 'default_value' => ''],
                ['key' => 'portfolio_url', 'label' => 'Portfolio / LinkedIn URL', 'type' => 'url', 'required' => true, 'hidden' => false, 'allow_prefill' => true, 'param_name' => '', 'options' => '', 'default_value' => ''],
                ['key' => 'cover_letter', 'label' => 'Cover Note', 'type' => 'textarea', 'required' => false, 'hidden' => false, 'allow_prefill' => true, 'param_name' => '', 'options' => '', 'default_value' => ''],
                ['key' => 'job_title', 'label' => 'Applied Position', 'type' => 'text', 'required' => false, 'hidden' => true, 'allow_prefill' => true, 'param_name' => '', 'options' => '', 'default_value' => ''],
                ['key' => 'department', 'label' => 'Department', 'type' => 'text', 'required' => false, 'hidden' => true, 'allow_prefill' => true, 'param_name' => '', 'options' => '', 'default_value' => ''],
                ['key' => 'recruiter_notes', 'label' => 'Recruiter Evaluation Notes', 'type' => 'textarea', 'required' => false, 'hidden' => true, 'allow_prefill' => true, 'param_name' => '', 'options' => '', 'default_value' => ''],
                ['key' => 'proposed_salary', 'label' => 'Proposed Offer Package', 'type' => 'text', 'required' => false, 'hidden' => true, 'allow_prefill' => true, 'param_name' => '', 'options' => '', 'default_value' => ''],
            ],
            'submission_settings_json' => [
                'require_auth' => false,
                'require_mobile_otp' => true,
                'allow_resubmission' => false,
                'max_entries' => null,
                'submit_button_label' => 'Submit Application',
                'save_partial_enabled' => false,
                'allow_query_prefill' => true,
            ],
            'confirmations_json' => [
                [
                    'id' => 'conf_app_default',
                    'name' => 'Default Application Tracker Redirect',
                    'is_default' => true,
                    'is_active' => true,
                    'type' => 'page',
                    'message' => 'Thank you {full_name}! Your application for {job_title} at {company_name} has been received. Tracking ID: {tracking_code}.',
                    'page_route' => 'careers.track',
                    'redirect_url' => '',
                    'query_string' => 'ref={tracking_code}',
                    'disable_auto_format' => false,
                    'condition' => ['enabled' => false, 'field' => '', 'operator' => 'is', 'value' => ''],
                ],
                [
                    'id' => 'conf_app_eng',
                    'name' => 'Engineering Fast-Track Message',
                    'is_default' => false,
                    'is_active' => false,
                    'type' => 'text',
                    'message' => 'Thanks {full_name}! Our Engineering leadership team reviews applications daily. Track real-time updates using {tracking_code}.',
                    'page_route' => '',
                    'redirect_url' => '',
                    'query_string' => '',
                    'disable_auto_format' => false,
                    'condition' => ['enabled' => true, 'field' => 'department', 'operator' => 'contains', 'value' => 'Engineering'],
                ],
            ],
            'notifications_json' => [
                [
                    'id' => 'notif_app_candidate',
                    'name' => 'Candidate Submission Confirmation',
                    'is_active' => true,
                    'event' => 'form_submitted',
                    'send_to_type' => 'field',
                    'send_to_email' => '',
                    'send_to_field' => 'email',
                    'send_to_role' => '',
                    'from_name' => $companyName . ' Careers',
                    'from_email' => $hrEmail,
                    'reply_to' => $hrEmail,
                    'cc' => '',
                    'bcc' => '',
                    'subject' => 'Application Received: {job_title} ({tracking_code})',
                    'message' => "Hi {full_name},\n\nWe have received your application for {job_title} at {company_name}.\nTracking Code: {tracking_code}\n\nYou can follow live status updates anytime on our Careers Tracker.",
                    'attach_files' => false,
                    'disable_auto_format' => false,
                    'condition' => ['enabled' => false, 'field' => '', 'operator' => 'is', 'value' => ''],
                ],
                [
                    'id' => 'notif_app_hr',
                    'name' => 'HR Team New Applicant Alert',
                    'is_active' => true,
                    'event' => 'form_submitted',
                    'send_to_type' => 'role',
                    'send_to_email' => $hrEmail,
                    'send_to_field' => '',
                    'send_to_role' => 'hr-manager',
                    'from_name' => $companyName . ' HRMS',
                    'from_email' => $hrEmail,
                    'reply_to' => '{email}',
                    'cc' => '',
                    'bcc' => '',
                    'subject' => 'New Verified Applicant: {full_name} — {job_title}',
                    'message' => "A new OTP-verified application has arrived.\n\nCandidate: {full_name} ({email})\nMobile: {mobile_number}\nRole: {job_title}\nTracking ID: {tracking_code}",
                    'attach_files' => true,
                    'disable_auto_format' => false,
                    'condition' => ['enabled' => false, 'field' => '', 'operator' => 'is', 'value' => ''],
                ],
            ],
            'workflow_settings_json' => [
                'workflow_name' => 'Recruitment Post-Submission Automation',
                'description' => 'Routes new applicants through HR screening input, Hiring Manager approval, Linked Onboarding Form, and HRIS Webhook sync.',
                'is_active' => true,
                'steps' => [
                    [
                        'id' => 'step_hr_screening_input',
                        'name' => 'HR Recruiter Screening Input',
                        'description' => 'Recruiter adds screening notes and proposed package before manager review.',
                        'type' => 'user_input',
                        'highlight' => 'blue',
                        'is_active' => true,
                        'condition' => ['enabled' => false, 'field' => '', 'operator' => 'is', 'value' => ''],
                        'schedule' => ['enabled' => false, 'mode' => 'delay', 'delay_value' => 0, 'delay_unit' => 'hours', 'run_at' => ''],
                        'due_days' => 2,
                        'expiration' => ['enabled' => false, 'days' => 7, 'action' => 'expire_step'],
                        'next_step' => 'next',
                        'assignee_roles' => ['hr-manager', 'recruiter'],
                        'assignee_users' => [],
                        'dynamic_assignee_field' => '',
                        'instructions' => 'Review candidate resume and enter initial screening notes and proposed compensation band.',
                        'display_fields' => ['full_name', 'email', 'mobile_number', 'resume', 'job_title', 'portfolio_url', 'cover_letter'],
                        'editable_fields' => ['recruiter_notes', 'proposed_salary'],
                        'required_fields' => ['recruiter_notes'],
                        'allow_resubmission' => true,
                        'confirmation_message' => 'Screening notes saved and forwarded to Hiring Manager approval.',
                        'send_email_notification' => true,
                    ],
                    [
                        'id' => 'step_hm_approval',
                        'name' => 'Hiring Manager Approval',
                        'description' => 'Hiring Manager approves candidate for offer/onboarding or rejects application.',
                        'type' => 'approval',
                        'highlight' => 'amber',
                        'is_active' => true,
                        'condition' => ['enabled' => false, 'field' => '', 'operator' => 'is', 'value' => ''],
                        'schedule' => ['enabled' => false, 'mode' => 'delay', 'delay_value' => 0, 'delay_unit' => 'hours', 'run_at' => ''],
                        'due_days' => 3,
                        'expiration' => ['enabled' => true, 'days' => 10, 'action' => 'expire_step'],
                        'next_step' => 'next',
                        'assignee_roles' => ['hiring-manager', 'hr-manager'],
                        'assignee_users' => [],
                        'dynamic_assignee_field' => '',
                        'instructions' => 'Review recruiter notes and candidate profile. Approve to trigger Onboarding Form & Offer notification, or Reject with feedback.',
                        'display_fields' => ['full_name', 'email', 'resume', 'job_title', 'portfolio_url', 'recruiter_notes', 'proposed_salary'],
                        'editable_fields' => ['proposed_salary'],
                        'approval_routing' => 'next',
                        'rejection_routing' => 'complete',
                        'approval_confirmation' => 'Candidate approved! Triggering next onboarding step.',
                        'rejection_confirmation' => 'Candidate marked as rejected in workflow.',
                        'approval_notification_subject' => 'Approved: {full_name} for {job_title}',
                        'rejection_notification_subject' => 'Update on your {job_title} application',
                        'require_comments' => false,
                    ],
                    [
                        'id' => 'step_onboarding_form',
                        'name' => 'Candidate Onboarding Form Submission',
                        'description' => 'Waits for Candidate Onboarding & KYC Form to be submitted before completing recruitment.',
                        'type' => 'form_submission',
                        'highlight' => 'violet',
                        'is_active' => true,
                        'condition' => ['enabled' => false, 'field' => '', 'operator' => 'is', 'value' => ''],
                        'schedule' => ['enabled' => false, 'mode' => 'delay', 'delay_value' => 0, 'delay_unit' => 'hours', 'run_at' => ''],
                        'due_days' => 5,
                        'expiration' => ['enabled' => false, 'days' => 14, 'action' => 'expire_step'],
                        'next_step' => 'next',
                        'assignee_roles' => ['hr-manager'],
                        'assignee_users' => [],
                        'target_form_slug' => 'candidate-onboarding',
                        'submission_instructions' => 'Complete the Candidate Onboarding & KYC Form using pre-mapped candidate details.',
                        'field_mappings' => [
                            ['source' => 'full_name', 'target' => 'full_name'],
                            ['source' => 'email', 'target' => 'email'],
                            ['source' => 'job_title', 'target' => 'role_title'],
                        ],
                        'default_values' => ['onboarding_status' => 'Documents Requested'],
                        'send_email_notification' => true,
                    ],
                    [
                        'id' => 'step_welcome_notify',
                        'name' => 'Send Welcome & Onboarding Confirmation',
                        'description' => 'Sends automated email confirmation once onboarding form is received.',
                        'type' => 'notification',
                        'highlight' => 'emerald',
                        'is_active' => true,
                        'condition' => ['enabled' => false, 'field' => '', 'operator' => 'is', 'value' => ''],
                        'schedule' => ['enabled' => false, 'mode' => 'delay', 'delay_value' => 0, 'delay_unit' => 'hours', 'run_at' => ''],
                        'due_days' => null,
                        'expiration' => ['enabled' => false, 'days' => 0, 'action' => 'expire_step'],
                        'next_step' => 'complete',
                        'send_to_type' => 'field',
                        'send_to_email' => '',
                        'send_to_field' => 'email',
                        'send_to_role' => '',
                        'cc' => $hrEmail,
                        'bcc' => '',
                        'reply_to' => $hrEmail,
                        'subject' => 'Welcome to {company_name}, {full_name}!',
                        'message' => "Congratulations {full_name}!\n\nYour onboarding details for {job_title} are complete. Our People Operations team will reach out with Day 1 instructions.",
                    ],
                ],
            ],
            'dashboard_display_json' => [
                'show_submitter' => true,
                'show_last_updated' => true,
                'displayed_fields' => ['full_name', 'job_title', 'proposed_salary'],
            ],
        ]);

        // 2. Candidate Onboarding & KYC Form (target for Form Connector)
        HrmsForm::create([
            'name' => 'Candidate Onboarding & KYC Form',
            'slug' => 'candidate-onboarding',
            'category' => 'onboarding',
            'description' => 'Collects pre-joining details, start date, equipment preference, and emergency contact. Used standalone or inside a Form Submission workflow step.',
            'status' => 'active',
            'is_system' => true,
            'fields_json' => [
                ['key' => 'full_name', 'label' => 'Employee Full Name', 'type' => 'text', 'required' => true, 'options' => '', 'default_value' => ''],
                ['key' => 'email', 'label' => 'Personal Email', 'type' => 'email', 'required' => true, 'options' => '', 'default_value' => ''],
                ['key' => 'role_title', 'label' => 'Joining Role', 'type' => 'text', 'required' => true, 'options' => '', 'default_value' => ''],
                ['key' => 'start_date', 'label' => 'Confirmed Start Date', 'type' => 'date', 'required' => true, 'options' => '', 'default_value' => ''],
                ['key' => 'workstation', 'label' => 'Laptop Preference', 'type' => 'select', 'required' => true, 'options' => 'MacBook Pro,Dell XPS Linux,ThinkPad Windows', 'default_value' => 'MacBook Pro'],
                ['key' => 'emergency_contact', 'label' => 'Emergency Contact Name & Phone', 'type' => 'text', 'required' => true, 'options' => '', 'default_value' => ''],
            ],
            'submission_settings_json' => [
                'require_auth' => false,
                'require_mobile_otp' => false,
                'allow_resubmission' => true,
                'max_entries' => null,
                'submit_button_label' => 'Submit Onboarding Package',
                'save_partial_enabled' => false,
            ],
            'confirmations_json' => [
                [
                    'id' => 'conf_onb_default',
                    'name' => 'Default Onboarding Thank You',
                    'is_default' => true,
                    'is_active' => true,
                    'type' => 'text',
                    'message' => 'Thank you {full_name}! Your onboarding package for {role_title} (Start Date: {start_date}) has been submitted. Reference: {entry_code}.',
                    'page_route' => '',
                    'redirect_url' => '',
                    'query_string' => '',
                    'disable_auto_format' => false,
                    'condition' => ['enabled' => false, 'field' => '', 'operator' => 'is', 'value' => ''],
                ],
            ],
            'notifications_json' => [
                [
                    'id' => 'notif_onb_it',
                    'name' => 'IT Provisioning Alert',
                    'is_active' => true,
                    'event' => 'form_submitted',
                    'send_to_type' => 'email',
                    'send_to_email' => $hrEmail,
                    'send_to_field' => '',
                    'send_to_role' => '',
                    'from_name' => $companyName . ' Onboarding',
                    'from_email' => $hrEmail,
                    'reply_to' => $hrEmail,
                    'cc' => '',
                    'bcc' => '',
                    'subject' => 'Provision {workstation} for {full_name} (Starts {start_date})',
                    'message' => "New hire onboarding received.\nName: {full_name}\nRole: {role_title}\nHardware: {workstation}\nStart Date: {start_date}",
                    'attach_files' => false,
                    'disable_auto_format' => false,
                    'condition' => ['enabled' => false, 'field' => '', 'operator' => 'is', 'value' => ''],
                ],
            ],
            'workflow_settings_json' => [
                'workflow_name' => 'Onboarding Provisioning & Verification',
                'description' => 'Verifies onboarding documents and optionally pushes new-hire data to external IT/payroll systems via webhook.',
                'is_active' => true,
                'steps' => [
                    [
                        'id' => 'step_onb_hr_verify',
                        'name' => 'HR KYC Verification Approval',
                        'description' => 'HR verifies start date and identity details before IT provisioning.',
                        'type' => 'approval',
                        'highlight' => 'emerald',
                        'is_active' => true,
                        'condition' => ['enabled' => false, 'field' => '', 'operator' => 'is', 'value' => ''],
                        'schedule' => ['enabled' => false, 'mode' => 'delay', 'delay_value' => 0, 'delay_unit' => 'hours', 'run_at' => ''],
                        'due_days' => 2,
                        'expiration' => ['enabled' => false, 'days' => 7, 'action' => 'expire_step'],
                        'next_step' => 'next',
                        'assignee_roles' => ['hr-manager'],
                        'assignee_users' => [],
                        'dynamic_assignee_field' => '',
                        'instructions' => 'Verify submitted start date, workstation selection, and emergency contact.',
                        'display_fields' => ['full_name', 'email', 'role_title', 'start_date', 'workstation', 'emergency_contact'],
                        'editable_fields' => ['start_date'],
                        'approval_routing' => 'next',
                        'rejection_routing' => 'complete',
                        'approval_confirmation' => 'Onboarding verified and approved.',
                        'rejection_confirmation' => 'Onboarding rejected for revision.',
                        'require_comments' => false,
                    ],
                    [
                        'id' => 'step_onb_webhook',
                        'name' => 'Payroll / IT Sync Webhook (Optional)',
                        'description' => 'Disabled by default — enable and enter your HRIS/Slack/Zapier webhook URL to auto-sync verified hires.',
                        'type' => 'outgoing_webhook',
                        'highlight' => 'violet',
                        'is_active' => false,
                        'condition' => ['enabled' => false, 'field' => '', 'operator' => 'is', 'value' => ''],
                        'schedule' => ['enabled' => false, 'mode' => 'delay', 'delay_value' => 0, 'delay_unit' => 'hours', 'run_at' => ''],
                        'due_days' => null,
                        'expiration' => ['enabled' => false, 'days' => 0, 'action' => 'expire_step'],
                        'next_step' => 'complete',
                        'request_url' => '',
                        'http_method' => 'POST',
                        'auth_type' => 'none',
                        'auth_token' => '',
                        'headers' => [['key' => 'X-Source', 'value' => 'HRMS-Workflow']],
                        'body_format' => 'json',
                        'field_mapping' => [
                            ['key' => 'employee_name', 'value' => '{full_name}'],
                            ['key' => 'email', 'value' => '{email}'],
                            ['key' => 'start_date', 'value' => '{start_date}'],
                            ['key' => 'laptop', 'value' => '{workstation}'],
                        ],
                    ],
                ],
            ],
            'dashboard_display_json' => [
                'show_submitter' => true,
                'show_last_updated' => true,
                'displayed_fields' => ['full_name', 'role_title', 'start_date'],
            ],
        ]);

        // 3. Employee Leave & HR Request Form
        HrmsForm::create([
            'name' => 'Employee Leave & HR Request Form',
            'slug' => 'employee-leave-request',
            'category' => 'hr_request',
            'description' => 'Internal leave, remote work, and HR policy requests with conditional manager approval and automated calendar/HR notifications.',
            'status' => 'active',
            'is_system' => true,
            'fields_json' => [
                ['key' => 'employee_name', 'label' => 'Employee Name', 'type' => 'text', 'required' => true, 'options' => '', 'default_value' => ''],
                ['key' => 'email', 'label' => 'Work Email', 'type' => 'email', 'required' => true, 'options' => '', 'default_value' => ''],
                ['key' => 'department', 'label' => 'Department', 'type' => 'select', 'required' => true, 'options' => 'Engineering,Operations,People & HR,Sales,Finance', 'default_value' => 'Engineering'],
                ['key' => 'request_type', 'label' => 'Request Type', 'type' => 'select', 'required' => true, 'options' => 'Annual Leave,Sick Leave,Work From Home,Equipment Reimbursement', 'default_value' => 'Annual Leave'],
                ['key' => 'days_requested', 'label' => 'Number of Days', 'type' => 'number', 'required' => true, 'options' => '', 'default_value' => '1'],
                ['key' => 'reason', 'label' => 'Details / Justification', 'type' => 'textarea', 'required' => true, 'options' => '', 'default_value' => ''],
            ],
            'submission_settings_json' => [
                'require_auth' => false,
                'require_mobile_otp' => false,
                'allow_resubmission' => true,
                'max_entries' => null,
                'submit_button_label' => 'Submit HR Request',
                'save_partial_enabled' => false,
            ],
            'confirmations_json' => [
                [
                    'id' => 'conf_leave_extended',
                    'name' => 'Extended Leave (>3 Days) Notice',
                    'is_default' => false,
                    'is_active' => true,
                    'type' => 'text',
                    'message' => 'Your {request_type} request for {days_requested} days ({entry_code}) requires both Manager and HR Manager sign-off. You will receive an email at {email} once decided.',
                    'page_route' => '',
                    'redirect_url' => '',
                    'query_string' => '',
                    'disable_auto_format' => false,
                    'condition' => ['enabled' => true, 'field' => 'days_requested', 'operator' => 'greater_than', 'value' => '3'],
                ],
                [
                    'id' => 'conf_leave_default',
                    'name' => 'Standard Request Confirmation',
                    'is_default' => true,
                    'is_active' => true,
                    'type' => 'text',
                    'message' => 'Thanks {employee_name}! Your {request_type} request ({entry_code}) has been routed to your manager for approval.',
                    'page_route' => '',
                    'redirect_url' => '',
                    'query_string' => '',
                    'disable_auto_format' => false,
                    'condition' => ['enabled' => false, 'field' => '', 'operator' => 'is', 'value' => ''],
                ],
            ],
            'notifications_json' => [
                [
                    'id' => 'notif_leave_submitter',
                    'name' => 'Employee Request Receipt',
                    'is_active' => true,
                    'event' => 'form_submitted',
                    'send_to_type' => 'field',
                    'send_to_email' => '',
                    'send_to_field' => 'email',
                    'send_to_role' => '',
                    'from_name' => $companyName . ' People Ops',
                    'from_email' => $hrEmail,
                    'reply_to' => $hrEmail,
                    'cc' => '',
                    'bcc' => '',
                    'subject' => 'HR Request Received: {request_type} ({entry_code})',
                    'message' => "Hi {employee_name},\n\nYour {request_type} request ({days_requested} days) is now in review.\nReference: {entry_code}",
                    'attach_files' => false,
                    'disable_auto_format' => false,
                    'condition' => ['enabled' => false, 'field' => '', 'operator' => 'is', 'value' => ''],
                ],
            ],
            'workflow_settings_json' => [
                'workflow_name' => 'Multi-Tier Leave & HR Approval',
                'description' => 'Manager approval for all requests, plus conditional HR Director approval when days > 3.',
                'is_active' => true,
                'steps' => [
                    [
                        'id' => 'step_mgr_leave',
                        'name' => 'Department Manager Approval',
                        'description' => 'First-level approval by department/hiring manager.',
                        'type' => 'approval',
                        'highlight' => 'blue',
                        'is_active' => true,
                        'condition' => ['enabled' => false, 'field' => '', 'operator' => 'is', 'value' => ''],
                        'schedule' => ['enabled' => false, 'mode' => 'delay', 'delay_value' => 0, 'delay_unit' => 'hours', 'run_at' => ''],
                        'due_days' => 2,
                        'expiration' => ['enabled' => true, 'days' => 5, 'action' => 'route_next'],
                        'next_step' => 'next',
                        'assignee_roles' => ['hiring-manager', 'hr-manager'],
                        'assignee_users' => [],
                        'dynamic_assignee_field' => '',
                        'instructions' => 'Approve or reject this {request_type} request for {employee_name} ({days_requested} days).',
                        'display_fields' => ['employee_name', 'department', 'request_type', 'days_requested', 'reason'],
                        'editable_fields' => [],
                        'approval_routing' => 'next',
                        'rejection_routing' => 'complete',
                        'approval_confirmation' => 'Manager approved request.',
                        'rejection_confirmation' => 'Manager rejected request.',
                        'require_comments' => true,
                    ],
                    [
                        'id' => 'step_hr_extended',
                        'name' => 'HR Sign-Off (Extended > 3 Days)',
                        'description' => 'Runs conditionally only when days_requested > 3.',
                        'type' => 'approval',
                        'highlight' => 'amber',
                        'is_active' => true,
                        'condition' => ['enabled' => true, 'field' => 'days_requested', 'operator' => 'greater_than', 'value' => '3'],
                        'schedule' => ['enabled' => false, 'mode' => 'delay', 'delay_value' => 0, 'delay_unit' => 'hours', 'run_at' => ''],
                        'due_days' => 2,
                        'expiration' => ['enabled' => false, 'days' => 7, 'action' => 'expire_step'],
                        'next_step' => 'next',
                        'assignee_roles' => ['hr-manager'],
                        'assignee_users' => [],
                        'dynamic_assignee_field' => '',
                        'instructions' => 'Extended leave (>3 days) requires final HR approval.',
                        'display_fields' => ['employee_name', 'department', 'request_type', 'days_requested', 'reason'],
                        'editable_fields' => [],
                        'approval_routing' => 'next',
                        'rejection_routing' => 'complete',
                        'approval_confirmation' => 'HR approved extended request.',
                        'rejection_confirmation' => 'HR rejected extended request.',
                        'require_comments' => false,
                    ],
                    [
                        'id' => 'step_leave_notify',
                        'name' => 'Send Final Decision Email',
                        'description' => 'Notifies employee when all approvals pass.',
                        'type' => 'notification',
                        'highlight' => 'emerald',
                        'is_active' => true,
                        'condition' => ['enabled' => false, 'field' => '', 'operator' => 'is', 'value' => ''],
                        'schedule' => ['enabled' => false, 'mode' => 'delay', 'delay_value' => 0, 'delay_unit' => 'hours', 'run_at' => ''],
                        'due_days' => null,
                        'expiration' => ['enabled' => false, 'days' => 0, 'action' => 'expire_step'],
                        'next_step' => 'complete',
                        'send_to_type' => 'field',
                        'send_to_email' => '',
                        'send_to_field' => 'email',
                        'send_to_role' => '',
                        'cc' => '',
                        'bcc' => '',
                        'reply_to' => $hrEmail,
                        'subject' => 'Approved: {request_type} ({entry_code})',
                        'message' => "Hi {employee_name},\n\nYour {request_type} request ({days_requested} days) has been fully approved!",
                    ],
                ],
            ],
            'dashboard_display_json' => [
                'show_submitter' => true,
                'show_last_updated' => true,
                'displayed_fields' => ['employee_name', 'request_type', 'days_requested'],
            ],
        ]);
    }

    /**
     * Evaluates a single conditional logic rule against entry data.
     */
    public static function evaluateCondition(?array $condition, array $data): bool
    {
        if (! is_array($condition) || empty($condition['enabled'])) {
            return true;
        }

        $field = trim((string) ($condition['field'] ?? ''));
        if ($field === '') {
            return true;
        }

        $operator = (string) ($condition['operator'] ?? 'is');
        $expected = trim((string) ($condition['value'] ?? ''));
        $actual = trim((string) ($data[$field] ?? ''));

        return match ($operator) {
            'is' => strcasecmp($actual, $expected) === 0,
            'is_not' => strcasecmp($actual, $expected) !== 0,
            'contains' => $expected !== '' && stripos($actual, $expected) !== false,
            'not_contains' => $expected === '' || stripos($actual, $expected) === false,
            'greater_than' => is_numeric($actual) && is_numeric($expected) && (float) $actual > (float) $expected,
            'less_than' => is_numeric($actual) && is_numeric($expected) && (float) $actual < (float) $expected,
            'not_empty' => $actual !== '',
            'empty' => $actual === '',
            default => true,
        };
    }

    /**
     * Replaces {merge_tags} in confirmation messages, emails, URLs, and webhook payloads.
     */
    public static function replaceMergeTags(string $template, FormEntry $entry, array $extra = []): string
    {
        if ($template === '') {
            return '';
        }

        $companyName = Setting::getValue('company_name', config('app.name', 'Company HRMS'));
        $data = is_array($entry->data_json) ? $entry->data_json : [];

        $replacements = array_merge([
            'entry_id' => (string) $entry->id,
            'entry_code' => (string) $entry->entry_code,
            'form_name' => (string) ($entry->form?->name ?? 'Form'),
            'company_name' => (string) $companyName,
            'submitter_name' => (string) ($entry->submitter_name ?? ($data['full_name'] ?? $data['employee_name'] ?? 'Submitter')),
            'submitter_email' => (string) ($entry->submitter_email ?? ($data['email'] ?? '')),
            'status' => $entry->statusLabel(),
            'submitted_at' => $entry->created_at?->format('M d, Y H:i') ?? now()->format('M d, Y H:i'),
            'tracking_code' => (string) ($data['tracking_code'] ?? $entry->entry_code),
        ], $extra);

        foreach ($data as $k => $v) {
            if (is_scalar($v)) {
                $replacements[(string) $k] = (string) $v;
            }
        }

        return preg_replace_callback('/\{([a-zA-Z0-9_.-]+)\}/', function (array $m) use ($replacements) {
            $key = $m[1];

            return array_key_exists($key, $replacements) ? $replacements[$key] : $m[0];
        }, $template) ?? $template;
    }

    /**
     * Full post-submission pipeline:
     * 1. Create FormEntry
     * 2. Resolve Confirmation (Text / Page / Redirect + Query String + Conditional Logic)
     * 3. Send Instant Form Notifications (Conditional Logic + Merge Tags)
     * 4. Execute Workflow Steps Engine
     * 5. Resume parent Form Submission step if this entry was triggered from a parent workflow
     *
     * @return array{entry: FormEntry, confirmation: array<string, mixed>}
     */
    public static function submitForm(HrmsForm $form, array $submittedData, array $context = []): array
    {
        self::ensureSchemaAndDefaults();

        $user = $context['user'] ?? auth()->user();
        $submitterName = (string) ($context['submitter_name']
            ?? $submittedData['full_name']
            ?? $submittedData['employee_name']
            ?? $user?->name
            ?? 'Guest Submitter');
        $submitterEmail = (string) ($context['submitter_email']
            ?? $submittedData['email']
            ?? $user?->email
            ?? '');

        $entry = FormEntry::create([
            'entry_code' => FormEntry::generateCode(),
            'form_id' => $form->id,
            'job_posting_id' => $context['job_posting_id'] ?? null,
            'job_application_id' => $context['job_application_id'] ?? null,
            'parent_entry_id' => $context['parent_entry_id'] ?? null,
            'submitter_user_id' => $user?->id,
            'submitter_name' => Str::limit($submitterName, 160, ''),
            'submitter_email' => Str::limit($submitterEmail, 180, ''),
            'data_json' => $submittedData,
            'workflow_status' => 'in_progress',
        ]);
        $entry->setRelation('form', $form);

        self::log($entry, 'entry_created', 'Form entry submitted.', 'success', [
            'form_slug' => $form->slug,
            'fields_count' => count($submittedData),
        ], $user);

        // Step 2: Instant Form Notifications
        self::dispatchFormNotifications($form, $entry, 'form_submitted');

        // Step 3: Resolve Confirmation rule
        $confirmation = self::resolveConfirmation($form, $entry);
        self::log($entry, 'confirmation_shown', 'Confirmation resolved: ' . ($confirmation['name'] ?? 'Default'), 'info', [
            'type' => $confirmation['type'] ?? 'text',
        ]);

        // Step 4: Start Workflow Engine (if workflow is active and has steps)
        $workflow = $form->workflowSettings();
        if (! empty($workflow['is_active']) && count($workflow['steps'] ?? []) > 0) {
            self::advanceWorkflow($entry, null, $user);
        } else {
            $entry->update([
                'workflow_status' => 'completed',
                'completed_at' => now(),
            ]);
            self::log($entry, 'workflow_completed', 'Entry completed (no active workflow steps configured).', 'success');
        }

        // Step 5: If this form was linked to a parent workflow's Form Submission step, resume parent!
        if ($entry->parent_entry_id) {
            $parent = FormEntry::with('form')->find($entry->parent_entry_id);
            if ($parent && $parent->workflow_status === 'waiting_form') {
                $parentStep = $parent->currentStepConfig();
                self::log($parent, 'form_submitted', "Linked form '{$form->name}' submitted ({$entry->entry_code}). Resuming workflow.", 'success', [
                    'child_entry_id' => $entry->id,
                    'child_entry_code' => $entry->entry_code,
                ], $user, $parentStep);

                $nextStepRef = (string) ($parentStep['next_step'] ?? 'next');
                self::advanceWorkflow($parent, $nextStepRef, $user);
            }
        }

        return [
            'entry' => $entry->fresh(['form', 'activityLogs']),
            'confirmation' => $confirmation,
        ];
    }

    /**
     * Resolves matching conditional confirmation or falls back to default.
     */
    public static function resolveConfirmation(HrmsForm $form, FormEntry $entry): array
    {
        $confirmations = $form->confirmations();
        $data = is_array($entry->data_json) ? $entry->data_json : [];

        $matched = null;
        $default = null;

        foreach ($confirmations as $conf) {
            if (! is_array($conf) || empty($conf['is_active'])) {
                continue;
            }
            if (! empty($conf['is_default'])) {
                $default = $conf;
                continue;
            }
            if (self::evaluateCondition($conf['condition'] ?? null, $data)) {
                $matched = $conf;
                break;
            }
        }

        $chosen = $matched ?? $default ?? [
            'name' => 'Default Confirmation',
            'type' => 'text',
            'message' => 'Thank you! Your submission ({entry_code}) has been received.',
            'page_route' => '',
            'redirect_url' => '',
            'query_string' => '',
            'disable_auto_format' => false,
        ];

        $message = self::replaceMergeTags((string) ($chosen['message'] ?? ''), $entry);
        $queryString = self::replaceMergeTags((string) ($chosen['query_string'] ?? ''), $entry);
        $redirectUrl = self::replaceMergeTags((string) ($chosen['redirect_url'] ?? ''), $entry);

        if ($redirectUrl !== '' && $queryString !== '') {
            $redirectUrl .= (str_contains($redirectUrl, '?') ? '&' : '?') . ltrim($queryString, '?&');
        }

        return [
            'name' => (string) ($chosen['name'] ?? 'Default Confirmation'),
            'type' => (string) ($chosen['type'] ?? 'text'),
            'message' => $message,
            'page_route' => (string) ($chosen['page_route'] ?? ''),
            'redirect_url' => $redirectUrl,
            'query_string' => $queryString,
            'disable_auto_format' => ! empty($chosen['disable_auto_format']),
        ];
    }

    /**
     * Dispatches all matching Form Notification rules for the given event.
     */
    public static function dispatchFormNotifications(HrmsForm $form, FormEntry $entry, string $event = 'form_submitted'): void
    {
        $data = is_array($entry->data_json) ? $entry->data_json : [];
        foreach ($form->notifications() as $notif) {
            if (! is_array($notif) || empty($notif['is_active'])) {
                continue;
            }
            if (($notif['event'] ?? 'form_submitted') !== $event) {
                continue;
            }
            if (! self::evaluateCondition($notif['condition'] ?? null, $data)) {
                continue;
            }

            self::sendEmailFromConfig($entry, $notif, null);
        }
    }

    /**
     * Advances a workflow entry to the next step (or specific step ID / 'complete').
     */
    public static function advanceWorkflow(FormEntry $entry, ?string $targetRef = null, ?User $actor = null): FormEntry
    {
        $form = $entry->form ?? HrmsForm::find($entry->form_id);
        if (! $form) {
            return $entry;
        }

        $steps = array_values($form->workflowSteps());
        if (count($steps) === 0) {
            return self::completeWorkflow($entry, $form, $actor);
        }

        // Guard against accidental infinite routing loops
        $maxIterations = 25;
        $iteration = 0;

        while ($iteration < $maxIterations) {
            $iteration++;

            $nextStep = self::resolveNextStep($steps, $entry->current_step_id, $targetRef);
            $targetRef = 'next'; // subsequent automatic steps advance sequentially unless overridden

            if (! $nextStep) {
                return self::completeWorkflow($entry, $form, $actor);
            }

            $stepId = (string) ($nextStep['id'] ?? ('step_' . $iteration));
            $stepName = (string) ($nextStep['name'] ?? 'Unnamed Step');
            $stepType = (string) ($nextStep['type'] ?? 'notification');
            $data = is_array($entry->data_json) ? $entry->data_json : [];

            // Check activation toggle
            if (array_key_exists('is_active', $nextStep) && ! $nextStep['is_active']) {
                $entry->current_step_id = $stepId;
                self::log($entry, 'step_skipped', "Step '{$stepName}' skipped (disabled).", 'info', [], $actor, $nextStep);
                continue;
            }

            // Check conditional logic
            if (! self::evaluateCondition($nextStep['condition'] ?? null, $data)) {
                $entry->current_step_id = $stepId;
                self::log($entry, 'step_skipped', "Step '{$stepName}' skipped (condition not met).", 'info', [
                    'condition' => $nextStep['condition'] ?? null,
                ], $actor, $nextStep);
                continue;
            }

            // Compute due & expiration timestamps
            $dueDays = isset($nextStep['due_days']) && is_numeric($nextStep['due_days']) && (int) $nextStep['due_days'] > 0
                ? (int) $nextStep['due_days']
                : null;
            $expEnabled = ! empty($nextStep['expiration']['enabled']);
            $expDays = $expEnabled && isset($nextStep['expiration']['days']) && is_numeric($nextStep['expiration']['days'])
                ? (int) $nextStep['expiration']['days']
                : null;

            $entry->update([
                'current_step_id' => $stepId,
                'current_step_name' => $stepName,
                'current_step_type' => $stepType,
                'step_started_at' => now(),
                'step_due_at' => $dueDays ? now()->addDays($dueDays) : null,
                'step_expires_at' => ($expDays && $expDays > 0) ? now()->addDays($expDays) : null,
            ]);

            self::log($entry, 'step_started', "Started {$stepType} step: {$stepName}", 'info', [
                'highlight' => $nextStep['highlight'] ?? 'none',
            ], $actor, $nextStep);

            // Interactive Human Steps -> pause workflow and assign to Inbox!
            if (in_array($stepType, ['approval', 'user_input', 'form_submission'], true)) {
                $assignedRoles = is_array($nextStep['assignee_roles'] ?? null) ? array_values($nextStep['assignee_roles']) : [];
                $assignedUsers = array_map('intval', is_array($nextStep['assignee_users'] ?? null) ? $nextStep['assignee_users'] : []);

                // Dynamic assignee resolution by email field
                $dynField = trim((string) ($nextStep['dynamic_assignee_field'] ?? ''));
                if ($dynField !== '' && ! empty($data[$dynField])) {
                    $dynUser = User::where('email', trim((string) $data[$dynField]))->first();
                    if ($dynUser && ! in_array($dynUser->id, $assignedUsers, true)) {
                        $assignedUsers[] = $dynUser->id;
                    }
                }

                $statusMap = [
                    'approval' => 'pending_approval',
                    'user_input' => 'pending_input',
                    'form_submission' => 'waiting_form',
                ];

                $entry->update([
                    'workflow_status' => $statusMap[$stepType],
                    'assigned_role_slugs_json' => $assignedRoles,
                    'assigned_user_ids_json' => $assignedUsers,
                ]);

                if ($stepType === 'form_submission') {
                    $targetSlug = (string) ($nextStep['target_form_slug'] ?? '');
                    $link = $targetSlug !== '' ? route('forms.public.show', ['form' => $targetSlug, 'parent_entry' => $entry->entry_code]) : '';
                    self::log($entry, 'form_requested', "Waiting for linked form submission ({$targetSlug}).", 'warning', [
                        'target_form_slug' => $targetSlug,
                        'submission_link' => $link,
                    ], $actor, $nextStep);
                }

                if (! empty($nextStep['send_email_notification']) && ! empty($assignedRoles)) {
                    self::sendEmailFromConfig($entry, [
                        'name' => $stepName . ' Assignment Alert',
                        'send_to_type' => 'role',
                        'send_to_role' => $assignedRoles[0],
                        'subject' => "Action Required: {$stepName} ({entry_code})",
                        'message' => (string) ($nextStep['instructions'] ?? $nextStep['submission_instructions'] ?? "A workflow task is waiting in your Inbox for {form_name} ({entry_code})."),
                    ], $nextStep);
                }

                return $entry->fresh();
            }

            // Incoming Webhook Pause Step -> wait for external authenticated HTTP POST callback
            if ($stepType === 'incoming_webhook') {
                $entry->update([
                    'workflow_status' => 'waiting_webhook',
                    'assigned_role_slugs_json' => ['super-admin', 'hr-manager'],
                    'assigned_user_ids_json' => [],
                ]);

                $callbackUrl = url('/api/webhooks/entries/' . $entry->entry_code . '/steps/' . $stepId);
                self::log($entry, 'webhook_waiting', "Workflow paused at Incoming Webhook step '{$stepName}'. Waiting for authenticated HTTP POST callback.", 'warning', [
                    'webhook_name' => (string) ($nextStep['webhook_name'] ?? $stepName),
                    'callback_url' => $callbackUrl,
                    'supported_formats' => ['application/json', 'application/x-www-form-urlencoded', 'multipart/form-data'],
                ], $actor, $nextStep);

                return $entry->fresh();
            }

            // Automated Steps -> execute immediately and continue routing!
            if ($stepType === 'notification') {
                self::sendEmailFromConfig($entry, $nextStep, $nextStep);
            } elseif ($stepType === 'outgoing_webhook') {
                self::executeOutgoingWebhook($entry, $nextStep);
            } elseif ($stepType === 'update_status') {
                self::executeUpdateStatusStep($entry, $nextStep, $actor);
            } elseif ($stepType === 'create_user') {
                self::executeCreateUserStep($entry, $nextStep, $actor);
            } elseif ($stepType === 'update_user') {
                self::executeUpdateUserStep($entry, $nextStep, $actor);
            } else {
                // custom_action
                self::log($entry, 'step_completed', "Executed custom action step '{$stepName}'.", 'success', [
                    'action_key' => $nextStep['custom_action_key'] ?? 'default',
                ], $actor, $nextStep);
            }

            $targetRef = (string) ($nextStep['next_step'] ?? 'next');
            if ($targetRef === 'complete') {
                return self::completeWorkflow($entry, $form, $actor);
            }
        }

        return $entry->fresh();
    }

    /**
     * Processes an Approval step decision (approve or reject), saves editable fields, logs comments, and routes.
     */
    public static function processApproval(
        FormEntry $entry,
        string $decision,
        ?string $comments,
        array $editedFields,
        ?User $actor
    ): array {
        $step = $entry->currentStepConfig();
        if (! $step || ($step['type'] ?? '') !== 'approval') {
            return ['ok' => false, 'message' => 'This entry is not currently on an Approval step.'];
        }

        // Apply allowed editable fields
        $editableKeys = is_array($step['editable_fields'] ?? null) ? $step['editable_fields'] : [];
        if (! empty($editableKeys) && ! empty($editedFields)) {
            $data = is_array($entry->data_json) ? $entry->data_json : [];
            foreach ($editableKeys as $key) {
                if (array_key_exists($key, $editedFields)) {
                    $data[$key] = $editedFields[$key];
                }
            }
            $entry->data_json = $data;
            $entry->save();
        }

        $isApproved = $decision === 'approve';
        $eventType = $isApproved ? 'approved' : 'rejected';
        $confirmation = self::replaceMergeTags(
            (string) ($isApproved
                ? ($step['approval_confirmation'] ?? 'Submission approved.')
                : ($step['rejection_confirmation'] ?? 'Submission rejected.')),
            $entry
        );

        self::log($entry, $eventType, trim((string) $comments) ?: ($isApproved ? 'Approved by reviewer.' : 'Rejected by reviewer.'), $isApproved ? 'success' : 'error', [
            'decision' => $decision,
            'edited_fields' => array_keys(array_intersect_key($editedFields, array_flip($editableKeys))),
        ], $actor, $step);

        // Send approval/rejection notification if configured
        $notifSubject = $isApproved
            ? ($step['approval_notification_subject'] ?? '')
            : ($step['rejection_notification_subject'] ?? '');
        if ($notifSubject !== '' && ! empty($entry->submitter_email)) {
            self::sendEmailFromConfig($entry, [
                'name' => $isApproved ? 'Approval Notification' : 'Rejection Notification',
                'send_to_type' => 'email',
                'send_to_email' => $entry->submitter_email,
                'subject' => $notifSubject,
                'message' => $confirmation . ($comments ? "\n\nReviewer Comments: {$comments}" : ''),
            ], $step);
        }

        $routeTarget = (string) ($isApproved
            ? ($step['approval_routing'] ?? 'next')
            : ($step['rejection_routing'] ?? 'complete'));

        if (! $isApproved && $routeTarget === 'complete') {
            $entry->update([
                'workflow_status' => 'rejected',
                'current_step_id' => null,
                'current_step_name' => null,
                'current_step_type' => null,
                'assigned_role_slugs_json' => [],
                'assigned_user_ids_json' => [],
                'completed_at' => now(),
            ]);

            return ['ok' => true, 'message' => $confirmation];
        }

        $entry->update(['workflow_status' => 'in_progress']);
        self::advanceWorkflow($entry, $routeTarget, $actor);

        return ['ok' => true, 'message' => $confirmation];
    }

    /**
     * Processes a User Input step submission, saves allowed fields, and advances to Next Step.
     */
    public static function processUserInput(
        FormEntry $entry,
        array $editedFields,
        ?string $note,
        ?User $actor
    ): array {
        $step = $entry->currentStepConfig();
        if (! $step || ($step['type'] ?? '') !== 'user_input') {
            return ['ok' => false, 'message' => 'This entry is not currently on a User Input step.'];
        }

        $editableKeys = is_array($step['editable_fields'] ?? null) ? $step['editable_fields'] : [];
        $requiredKeys = is_array($step['required_fields'] ?? null) ? $step['required_fields'] : [];
        $data = is_array($entry->data_json) ? $entry->data_json : [];

        foreach ($editableKeys as $key) {
            if (array_key_exists($key, $editedFields)) {
                $data[$key] = is_string($editedFields[$key]) ? trim($editedFields[$key]) : $editedFields[$key];
            }
        }

        foreach ($requiredKeys as $reqKey) {
            if (trim((string) ($data[$reqKey] ?? '')) === '') {
                return ['ok' => false, 'message' => 'Required field missing: ' . Str::headline($reqKey)];
            }
        }

        $entry->update([
            'data_json' => $data,
            'workflow_status' => 'in_progress',
        ]);

        self::log($entry, 'user_input_saved', trim((string) $note) ?: 'User input fields updated.', 'success', [
            'updated_fields' => $editableKeys,
        ], $actor, $step);

        $confirmation = self::replaceMergeTags(
            (string) ($step['confirmation_message'] ?? 'Information updated and workflow advanced.'),
            $entry
        );

        $nextRef = (string) ($step['next_step'] ?? 'next');
        self::advanceWorkflow($entry, $nextRef, $actor);

        return ['ok' => true, 'message' => $confirmation];
    }

    /**
     * Evaluates expired pending steps and executes configured expiration actions.
     */
    public static function processExpirations(): int
    {
        self::ensureSchemaAndDefaults();

        $expiredEntries = FormEntry::with('form')
            ->whereIn('workflow_status', ['pending_approval', 'pending_input', 'waiting_form', 'waiting_webhook'])
            ->whereNotNull('step_expires_at')
            ->where('step_expires_at', '<=', now())
            ->get();

        $count = 0;
        foreach ($expiredEntries as $entry) {
            $step = $entry->currentStepConfig();
            $action = (string) ($step['expiration']['action'] ?? 'expire_step');

            self::log($entry, 'step_expired', "Step '{$entry->current_step_name}' expired (action: {$action}).", 'warning', [], null, $step);

            if ($action === 'route_next') {
                self::advanceWorkflow($entry, 'next', null);
            } elseif ($action === 'mark_rejected') {
                $entry->update([
                    'workflow_status' => 'rejected',
                    'current_step_id' => null,
                    'current_step_name' => null,
                    'current_step_type' => null,
                    'completed_at' => now(),
                ]);
            } else {
                $entry->update([
                    'workflow_status' => 'expired',
                    'completed_at' => now(),
                ]);
            }
            $count++;
        }

        return $count;
    }

    /**
     * Executes an Outgoing Webhook step with URL scheme/SSRF safety checks, auth headers, and JSON field mapping.
     */
    private static function executeOutgoingWebhook(FormEntry $entry, array $step): void
    {
        $url = self::replaceMergeTags(trim((string) ($step['request_url'] ?? '')), $entry);
        $method = strtoupper((string) ($step['http_method'] ?? 'POST'));
        if (! in_array($method, ['GET', 'POST', 'PUT', 'PATCH'], true)) {
            $method = 'POST';
        }

        if ($url === '' || ! self::isSafeExternalUrl($url)) {
            self::log($entry, 'webhook_sent', 'Outgoing webhook skipped: URL is empty or not a valid public HTTP(S) endpoint.', 'warning', [
                'url' => $url,
                'method' => $method,
            ], null, $step);

            return;
        }

        $headers = ['Accept' => 'application/json'];
        foreach ((array) ($step['headers'] ?? []) as $h) {
            $hk = trim((string) ($h['key'] ?? ''));
            $hv = self::replaceMergeTags(trim((string) ($h['value'] ?? '')), $entry);
            if ($hk !== '') {
                $headers[$hk] = $hv;
            }
        }

        $authType = (string) ($step['auth_type'] ?? 'none');
        $authToken = trim((string) ($step['auth_token'] ?? ''));
        if ($authType === 'bearer' && $authToken !== '') {
            $headers['Authorization'] = 'Bearer ' . $authToken;
        } elseif ($authType === 'basic' && $authToken !== '') {
            $headers['Authorization'] = 'Basic ' . base64_encode($authToken);
        } elseif ($authType === 'api_key' && $authToken !== '') {
            $headers['X-API-Key'] = $authToken;
        }

        $payload = [
            'entry_code' => $entry->entry_code,
            'form' => $entry->form?->slug,
            'submitted_at' => $entry->created_at?->toIso8601String(),
        ];
        $mapping = (array) ($step['field_mapping'] ?? []);
        if (count($mapping) > 0) {
            foreach ($mapping as $m) {
                $mk = trim((string) ($m['key'] ?? ''));
                $mv = self::replaceMergeTags((string) ($m['value'] ?? ''), $entry);
                if ($mk !== '') {
                    $payload[$mk] = $mv;
                }
            }
        } else {
            $payload['data'] = $entry->data_json ?? [];
        }

        try {
            $request = Http::timeout(10)->withHeaders($headers);
            $response = match ($method) {
                'GET' => $request->get($url, $payload),
                'PUT' => $request->put($url, $payload),
                'PATCH' => $request->patch($url, $payload),
                default => $request->post($url, $payload),
            };

            $ok = $response->successful();
            self::log($entry, 'webhook_sent', "Webhook {$method} {$url} returned HTTP {$response->status()}.", $ok ? 'success' : 'error', [
                'url' => $url,
                'method' => $method,
                'http_status' => $response->status(),
                'response_excerpt' => Str::limit($response->body(), 400),
            ], null, $step);
        } catch (Throwable $e) {
            self::log($entry, 'webhook_sent', 'Webhook request failed: ' . $e->getMessage(), 'error', [
                'url' => $url,
                'method' => $method,
            ], null, $step);
        }
    }

    private static function isSafeExternalUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (! is_array($parts)) {
            return false;
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return false;
        }
        if (in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0', '169.254.169.254'], true)) {
            return false;
        }
        $ip = gethostbyname($host);
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }

        return true;
    }

    private static function executeUpdateStatusStep(FormEntry $entry, array $step, ?User $actor): void
    {
        $targetStatus = trim((string) ($step['target_status'] ?? ''));
        if ($targetStatus !== '' && $entry->job_application_id) {
            $app = JobApplication::find($entry->job_application_id);
            if ($app) {
                $app->update(['status' => $targetStatus]);
            }
        }
        self::log($entry, 'status_updated', "Automated status update applied ({$targetStatus}).", 'success', [
            'target_status' => $targetStatus,
        ], $actor, $step);
    }

    private static function executeCreateUserStep(FormEntry $entry, array $step, ?User $actor): void
    {
        $data = is_array($entry->data_json) ? $entry->data_json : [];
        $email = trim((string) ($data['email'] ?? $entry->submitter_email ?? ''));
        $name = trim((string) ($data['full_name'] ?? $data['employee_name'] ?? $entry->submitter_name ?? 'New Staff'));
        $roleSlug = trim((string) ($step['target_role_slug'] ?? 'interviewer'));

        if ($email === '' || User::where('email', $email)->exists()) {
            self::log($entry, 'user_registration', 'User creation skipped (email missing or already registered).', 'warning', [
                'email' => $email,
            ], $actor, $step);

            return;
        }

        $role = Role::where('slug', $roleSlug)->first() ?? Role::first();
        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make(Str::random(16)),
            'role_id' => $role?->id,
            'is_active' => true,
        ]);

        self::log($entry, 'user_registration', "Created HRMS staff user account for {$user->email} ({$role?->name}).", 'success', [
            'user_id' => $user->id,
        ], $actor, $step);
    }

    private static function executeUpdateUserStep(FormEntry $entry, array $step, ?User $actor): void
    {
        $data = is_array($entry->data_json) ? $entry->data_json : [];
        $email = trim((string) ($data['email'] ?? $entry->submitter_email ?? ''));
        $user = $email !== '' ? User::where('email', $email)->first() : null;
        if (! $user) {
            self::log($entry, 'user_updated', "No existing user found matching {$email}.", 'warning', [], $actor, $step);

            return;
        }

        $newName = trim((string) ($data['full_name'] ?? $data['employee_name'] ?? ''));
        if ($newName !== '') {
            $user->update(['name' => $newName]);
        }

        self::log($entry, 'user_updated', "Updated user profile for {$user->email}.", 'success', [
            'user_id' => $user->id,
        ], $actor, $step);
    }

    private static function sendEmailFromConfig(FormEntry $entry, array $config, ?array $step): void
    {
        $data = is_array($entry->data_json) ? $entry->data_json : [];
        $sendToType = (string) ($config['send_to_type'] ?? 'email');
        $recipients = [];

        if ($sendToType === 'field') {
            $fieldKey = (string) ($config['send_to_field'] ?? 'email');
            $val = trim((string) ($data[$fieldKey] ?? $entry->submitter_email ?? ''));
            if ($val !== '') {
                $recipients[] = $val;
            }
        } elseif ($sendToType === 'role') {
            $roleSlug = (string) ($config['send_to_role'] ?? '');
            if ($roleSlug !== '') {
                $role = Role::where('slug', $roleSlug)->first();
                if ($role) {
                    $recipients = User::where('role_id', $role->id)->where('is_active', true)->pluck('email')->all();
                }
            }
            if (empty($recipients) && ! empty($config['send_to_email'])) {
                $recipients[] = trim((string) $config['send_to_email']);
            }
        } else {
            $raw = self::replaceMergeTags((string) ($config['send_to_email'] ?? ''), $entry);
            foreach (explode(',', $raw) as $addr) {
                $addr = trim($addr);
                if (filter_var($addr, FILTER_VALIDATE_EMAIL)) {
                    $recipients[] = $addr;
                }
            }
        }

        $recipients = array_values(array_unique(array_filter($recipients, fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))));
        $subject = self::replaceMergeTags((string) ($config['subject'] ?? 'Workflow Notification ({entry_code})'), $entry);
        $body = self::replaceMergeTags((string) ($config['message'] ?? ''), $entry);

        $cc = array_values(array_filter(array_map('trim', explode(',', self::replaceMergeTags((string) ($config['cc'] ?? ''), $entry))), fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));
        $bcc = array_values(array_filter(array_map('trim', explode(',', self::replaceMergeTags((string) ($config['bcc'] ?? ''), $entry))), fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));
        $replyTo = self::replaceMergeTags(trim((string) ($config['reply_to'] ?? '')), $entry);

        if (empty($recipients)) {
            self::log($entry, 'notification_sent', 'Notification skipped (no valid recipient email resolved).', 'warning', [
                'notification' => $config['name'] ?? 'Notification',
                'subject' => $subject,
            ], null, $step);

            return;
        }

        $attachFiles = ! empty($config['attach_files']);
        $attachments = [];
        if ($attachFiles) {
            foreach (self::resolveEntryAttachments($entry) as $att) {
                if (! empty($att['exists']) && ! empty($att['path'])) {
                    $attachments[] = Storage::disk('local')->path((string) $att['path']);
                }
            }
        }

        $delivered = false;
        $errorMsg = null;
        try {
            $mailer = config('mail.default');
            if ($mailer && $mailer !== 'array') {
                Mail::raw($body, function ($message) use ($recipients, $subject, $cc, $bcc, $replyTo, $attachments) {
                    $message->to($recipients)->subject($subject);
                    if (! empty($cc)) {
                        $message->cc($cc);
                    }
                    if (! empty($bcc)) {
                        $message->bcc($bcc);
                    }
                    if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
                        $message->replyTo($replyTo);
                    }
                    foreach ($attachments as $absPath) {
                        if (is_file($absPath)) {
                            $message->attach($absPath);
                        }
                    }
                });
                $delivered = true;
            }
        } catch (Throwable $e) {
            $errorMsg = $e->getMessage();
        }

        self::log(
            $entry,
            'notification_sent',
            ($delivered ? 'Email sent' : 'Email logged (SMTP delivery skipped/failed)') . ' to ' . implode(', ', $recipients) . ' — ' . $subject,
            $errorMsg ? 'warning' : 'success',
            [
                'notification' => $config['name'] ?? ($step['name'] ?? 'Notification'),
                'to' => $recipients,
                'cc' => $cc,
                'bcc' => $bcc,
                'subject' => $subject,
                'error' => $errorMsg,
            ],
            null,
            $step
        );
    }

    private static function resolveNextStep(array $steps, ?string $currentStepId, ?string $targetRef): ?array
    {
        if ($targetRef === 'complete') {
            return null;
        }

        if ($targetRef && $targetRef !== 'next') {
            foreach ($steps as $st) {
                if (($st['id'] ?? '') === $targetRef) {
                    return $st;
                }
            }
        }

        if ($currentStepId === null || $currentStepId === '') {
            return $steps[0] ?? null;
        }

        foreach ($steps as $idx => $st) {
            if (($st['id'] ?? '') === $currentStepId) {
                return $steps[$idx + 1] ?? null;
            }
        }

        return null;
    }

    private static function completeWorkflow(FormEntry $entry, HrmsForm $form, ?User $actor): FormEntry
    {
        $entry->update([
            'workflow_status' => 'completed',
            'current_step_id' => null,
            'current_step_name' => null,
            'current_step_type' => null,
            'assigned_role_slugs_json' => [],
            'assigned_user_ids_json' => [],
            'completed_at' => now(),
        ]);

        self::log($entry, 'workflow_completed', 'Workflow completed successfully.', 'success', [], $actor);
        self::dispatchFormNotifications($form, $entry, 'workflow_completed');

        return $entry->fresh();
    }

    public static function log(
        FormEntry $entry,
        string $eventType,
        string $notes,
        string $status = 'info',
        array $meta = [],
        ?User $actor = null,
        ?array $step = null
    ): WorkflowActivityLog {
        return WorkflowActivityLog::create([
            'form_entry_id' => $entry->id,
            'step_id' => $step['id'] ?? $entry->current_step_id,
            'step_name' => $step['name'] ?? $entry->current_step_name,
            'step_type' => $step['type'] ?? $entry->current_step_type,
            'event_type' => $eventType,
            'actor_user_id' => $actor?->id,
            'actor_name' => $actor?->name ?? 'Workflow Engine',
            'status' => $status,
            'notes' => $notes,
            'meta_json' => $meta,
        ]);
    }

    /**
     * Extracts a value from nested JSON objects/arrays using dot notation (e.g. "candidate.contact.email" or "items.0.name").
     */
    public static function extractNestedValue(array $payload, string $path): mixed
    {
        $path = trim($path);
        if ($path === '') {
            return null;
        }
        if (array_key_exists($path, $payload)) {
            return $payload[$path];
        }

        $segments = explode('.', $path);
        $current = $payload;
        foreach ($segments as $segment) {
            if (is_array($current) && array_key_exists($segment, $current)) {
                $current = $current[$segment];
            } else {
                return null;
            }
        }

        return $current;
    }

    /**
     * Sanitizes an incoming webhook value according to the target form field type.
     * Supports arrays (checkboxes / multi-select) and complex sub-field objects (names, addresses).
     */
    public static function sanitizeIncomingValue(mixed $value, string $fieldType): string
    {
        if (is_array($value)) {
            $flat = [];
            array_walk_recursive($value, function ($item) use (&$flat) {
                if (is_scalar($item) || is_bool($item)) {
                    $str = trim(strip_tags((string) (is_bool($item) ? ($item ? 'Yes' : 'No') : $item)));
                    if ($str !== '') {
                        $flat[] = $str;
                    }
                }
            });
            $clean = implode(', ', $flat);
        } elseif (is_bool($value)) {
            $clean = $value ? 'Yes' : 'No';
        } else {
            $clean = trim(strip_tags((string) $value));
        }

        return match ($fieldType) {
            'email' => (string) (filter_var($clean, FILTER_SANITIZE_EMAIL) ?: ''),
            'url' => (string) (filter_var($clean, FILTER_SANITIZE_URL) ?: ''),
            'number' => preg_replace('/[^0-9.\-]/', '', $clean) ?? '',
            'phone' => preg_replace('/[^0-9+\-\s()]/', '', $clean) ?? '',
            'checkbox' => in_array(strtolower($clean), ['1', 'true', 'yes', 'on'], true) ? 'Yes' : ($clean !== '' ? $clean : 'No'),
            'date' => substr($clean, 0, 20),
            'file' => Str::limit(preg_replace('/[^a-zA-Z0-9._\-\/:]/', '_', $clean) ?? '', 300, ''),
            default => Str::limit($clean, 4000, ''),
        };
    }

    /**
     * Resolves allowed upload extensions for a 'file' field intersected with safe non-executable extensions.
     *
     * @return array<int, string>
     */
    public static function allowedFileExtensionsForField(array $field): array
    {
        $raw = strtolower((string) ($field['options'] ?? ''));
        if (trim($raw) !== '') {
            $parsed = array_values(array_filter(array_map(function ($ext) {
                return ltrim(trim($ext), '. ');
            }, explode(',', $raw))));
            $safe = array_values(array_intersect($parsed, self::SAFE_UPLOAD_EXTENSIONS));
            if (! empty($safe)) {
                return $safe;
            }
        }

        return self::DEFAULT_UPLOAD_EXTENSIONS;
    }

    /**
     * Stores an uploaded form file safely on the private local disk using a randomized filename.
     */
    public static function normalizeFieldWidth(mixed $width, string $type = 'text', bool $isMobileOtp = false): string
    {
        if (is_string($width) && in_array($width, ['full', '1/2', '1/3', '1/4'], true)) {
            return $width;
        }

        return ($type === 'textarea' || $type === 'file' || $isMobileOtp) ? 'full' : '1/2';
    }

    public static function fieldWidthColClass(array $field, bool $isMobileOtp = false): string
    {
        $width = self::normalizeFieldWidth(
            $field['width'] ?? null,
            (string) ($field['type'] ?? 'text'),
            $isMobileOtp
        );

        return match ($width) {
            'full' => 'md:col-span-12',
            '1/3' => 'md:col-span-4',
            '1/4' => 'md:col-span-3',
            default => 'md:col-span-6',
        };
    }

    public static function storeUploadedFormFile(UploadedFile $file, int $formId): string
    {
        return (string) $file->store("form-uploads/{$formId}", 'local');
    }

    public static function isSafeAttachmentPath(mixed $val): bool
    {
        if (! is_string($val) || trim($val) === '' || str_contains($val, '..') || str_contains($val, "\0")) {
            return false;
        }

        return str_starts_with($val, 'form-uploads/') || str_starts_with($val, 'resumes/');
    }

    public static function isInlineViewableAttachment(string $path): bool
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return in_array($ext, ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'txt'], true);
    }

    public static function isImageAttachment(string $path): bool
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true);
    }

    /**
     * Resolves all file/attachment fields (defined on the form, present in entry data, or linked via jobApplication->resume_path).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function resolveEntryAttachments(FormEntry $entry): array
    {
        $entry->loadMissing(['form', 'jobApplication']);
        $data = is_array($entry->data_json) ? $entry->data_json : [];
        $linkedResume = $entry->jobApplication?->resume_path;

        $items = [];
        $seenKeys = [];
        $seenPaths = [];

        $appendItem = function (string $key, string $label, string $path, bool $required = false) use (&$items, &$seenKeys, &$seenPaths) {
            $seenKeys[$key] = true;
            $safePath = self::isSafeAttachmentPath($path) ? $path : '';
            if ($safePath !== '') {
                $seenPaths[$safePath] = true;
            }
            $exists = $safePath !== '' && Storage::disk('local')->exists($safePath);
            $sizeLabel = '';
            if ($exists) {
                try {
                    $bytes = (int) Storage::disk('local')->size($safePath);
                    $sizeLabel = $bytes >= 1048576
                        ? number_format($bytes / 1048576, 2) . ' MB'
                        : max(1, (int) round($bytes / 1024)) . ' KB';
                } catch (Throwable) {
                    $sizeLabel = '';
                }
            }

            $items[] = [
                'key' => $key,
                'label' => $label,
                'path' => $safePath,
                'filename' => $safePath !== '' ? basename($safePath) : ($path !== '' ? basename($path) : ''),
                'exists' => $exists,
                'size_label' => $sizeLabel,
                'is_inline' => $safePath !== '' && self::isInlineViewableAttachment($safePath),
                'is_image' => $safePath !== '' && self::isImageAttachment($safePath),
                'required' => $required,
            ];
        };

        $fields = $entry->form ? $entry->form->fields() : [];
        foreach ($fields as $field) {
            $k = (string) ($field['key'] ?? '');
            if ($k === '') {
                continue;
            }
            $type = (string) ($field['type'] ?? 'text');
            $rawVal = $data[$k] ?? '';
            $isFileField = $type === 'file' || self::isSafeAttachmentPath($rawVal);
            if (! $isFileField) {
                continue;
            }

            $path = is_string($rawVal) ? $rawVal : '';
            if ($path === '' && ($k === 'resume' || $k === 'cv') && is_string($linkedResume) && $linkedResume !== '') {
                $path = $linkedResume;
            }

            $appendItem($k, (string) ($field['label'] ?? Str::headline($k)), $path, ! empty($field['required']));
        }

        foreach ($data as $k => $v) {
            $key = (string) $k;
            if (isset($seenKeys[$key])) {
                continue;
            }
            if (self::isSafeAttachmentPath($v)) {
                $appendItem($key, Str::headline($key), (string) $v, false);
            }
        }

        if (is_string($linkedResume) && self::isSafeAttachmentPath($linkedResume) && ! isset($seenPaths[$linkedResume]) && ! isset($seenKeys['resume'])) {
            $appendItem('resume', 'Resume / CV', $linkedResume, false);
        }

        return $items;
    }

    /**
     * Resolves prefill values for every field of a form from URL query parameters and base defaults.
     *
     * @param  array<string, mixed>  $baseDefaults
     * @return array<string, string>
     */
    public static function resolveQueryPrefillValues(HrmsForm $form, Request $request, array $baseDefaults = []): array
    {
        $settings = $form->submissionSettings();
        $formAllowsPrefill = ! array_key_exists('allow_query_prefill', $settings) || ! empty($settings['allow_query_prefill']);
        $resolved = [];

        foreach ($baseDefaults as $bk => $bv) {
            if (is_scalar($bv)) {
                $resolved[(string) $bk] = (string) $bv;
            }
        }

        foreach ($form->fields() as $field) {
            $key = (string) ($field['key'] ?? '');
            if ($key === '') {
                continue;
            }

            $type = (string) ($field['type'] ?? 'text');
            $val = array_key_exists($key, $resolved)
                ? $resolved[$key]
                : (string) ($field['default_value'] ?? '');

            $fieldAllowsPrefill = ! array_key_exists('allow_prefill', $field) || ! empty($field['allow_prefill']);
            if ($formAllowsPrefill && $fieldAllowsPrefill && $type !== 'file') {
                $paramName = trim((string) ($field['param_name'] ?? ''));
                $queryRaw = null;
                if ($paramName !== '' && $request->query->has($paramName)) {
                    $queryRaw = $request->query($paramName);
                } elseif ($request->query->has($key)) {
                    $queryRaw = $request->query($key);
                }

                if ($queryRaw !== null) {
                    $val = self::sanitizeIncomingValue($queryRaw, $type);
                }
            }

            $resolved[$key] = $val;
        }

        return $resolved;
    }

    /**
     * One-time idempotent migration for legacy installations whose seeded Job Application Form
     * predated the dynamic file-upload resume field and per-field hidden flags.
     */
    private static function migrateJobApplicationFormFieldsOnce(): void
    {
        if (! Schema::hasTable('settings') || ! Schema::hasTable('hrms_forms')) {
            return;
        }
        if (Setting::getValue('migrated_job_app_fields_v2', '') === '1') {
            return;
        }

        $form = HrmsForm::where('slug', 'job-application')->first();
        if ($form) {
            $fields = $form->fields();
            $hasResume = collect($fields)->contains(fn ($f) => ($f['key'] ?? '') === 'resume' || ($f['type'] ?? '') === 'file');
            $internalHiddenKeys = ['job_title', 'department', 'recruiter_notes', 'proposed_salary'];
            $updated = [];

            foreach ($fields as $f) {
                $k = (string) ($f['key'] ?? '');
                if (! array_key_exists('hidden', $f)) {
                    $f['hidden'] = in_array($k, $internalHiddenKeys, true);
                }
                if ($k === 'job_title') {
                    $f['required'] = false;
                }
                if (! array_key_exists('allow_prefill', $f)) {
                    $f['allow_prefill'] = ($f['type'] ?? 'text') !== 'file';
                }
                if (! array_key_exists('param_name', $f)) {
                    $f['param_name'] = '';
                }
                $updated[] = $f;
                if ($k === 'mobile_number' && ! $hasResume) {
                    $updated[] = [
                        'key' => 'resume',
                        'label' => 'Resume / CV',
                        'type' => 'file',
                        'required' => true,
                        'hidden' => false,
                        'allow_prefill' => false,
                        'param_name' => '',
                        'options' => 'pdf,doc,docx',
                        'default_value' => '',
                    ];
                    $hasResume = true;
                }
            }

            $sub = $form->submissionSettings();
            $sub['allow_query_prefill'] = true;

            $form->update([
                'fields_json' => $updated,
                'submission_settings_json' => $sub,
            ]);
        }

        Setting::setValue('migrated_job_app_fields_v2', '1', 'forms');
    }

    /**
     * Maps and sanitizes incoming webhook parameters to form fields, with optional business-rule validation.
     *
     * @return array{ok: bool, data: array<string, string>, errors: array<string, string>}
     */
    public static function mapIncomingPayload(
        HrmsForm $form,
        array $payload,
        array $mappings,
        bool $enforceValidation = false,
        bool $isNewEntry = false
    ): array {
        $fieldsByKey = [];
        foreach ($form->fields() as $field) {
            if (! empty($field['key'])) {
                $fieldsByKey[(string) $field['key']] = $field;
            }
        }

        $mapped = [];

        if (count($mappings) > 0) {
            foreach ($mappings as $map) {
                $targetField = trim((string) ($map['field'] ?? $map['target'] ?? $map['key'] ?? ''));
                $sourceParam = trim((string) ($map['param'] ?? $map['source'] ?? $map['value'] ?? ''));
                if ($targetField === '' || $sourceParam === '') {
                    continue;
                }
                // Support composite sub-field templates like "{first_name} {last_name}" or dot paths
                if (str_contains($sourceParam, '{')) {
                    $resolved = preg_replace_callback('/\{([a-zA-Z0-9_.\-]+)\}/', function ($m) use ($payload) {
                        $val = self::extractNestedValue($payload, $m[1]);
                        return is_scalar($val) ? (string) $val : '';
                    }, $sourceParam);
                    $rawValue = trim((string) $resolved);
                } else {
                    $rawValue = self::extractNestedValue($payload, $sourceParam);
                }

                if ($rawValue !== null) {
                    $fieldType = (string) ($fieldsByKey[$targetField]['type'] ?? 'text');
                    $mapped[$targetField] = self::sanitizeIncomingValue($rawValue, $fieldType);
                }
            }
        } else {
            // Direct key matching when no explicit parameter mapping list is provided
            foreach ($fieldsByKey as $key => $field) {
                $rawValue = self::extractNestedValue($payload, $key);
                if ($rawValue !== null) {
                    $mapped[$key] = self::sanitizeIncomingValue($rawValue, (string) ($field['type'] ?? 'text'));
                }
            }
        }

        $errors = [];
        if ($enforceValidation) {
            foreach ($fieldsByKey as $key => $field) {
                $val = $mapped[$key] ?? null;
                if ($isNewEntry && ! empty($field['required']) && ($val === null || trim($val) === '')) {
                    $errors[$key] = ($field['label'] ?? $key) . ' is required.';
                    continue;
                }
                if ($val !== null && $val !== '') {
                    $type = (string) ($field['type'] ?? 'text');
                    if ($type === 'email' && ! filter_var($val, FILTER_VALIDATE_EMAIL)) {
                        $errors[$key] = ($field['label'] ?? $key) . ' must be a valid email address.';
                    } elseif ($type === 'url' && ! filter_var($val, FILTER_VALIDATE_URL)) {
                        $errors[$key] = ($field['label'] ?? $key) . ' must be a valid URL.';
                    } elseif ($type === 'select' && ! empty($field['options'])) {
                        $allowed = array_values(array_filter(array_map('trim', explode(',', (string) $field['options']))));
                        if (count($allowed) > 0 && ! in_array($val, $allowed, true)) {
                            $errors[$key] = ($field['label'] ?? $key) . ' must be one of: ' . implode(', ', $allowed);
                        }
                    }
                }
            }
        }

        return [
            'ok' => count($errors) === 0,
            'data' => $mapped,
            'errors' => $errors,
        ];
    }

    /**
     * Functionality 1: Create a new form entry from an external Incoming Webhook and start its workflow.
     */
    public static function createEntryFromIncomingWebhook(
        HrmsForm $form,
        array $webhookConfig,
        array $payload,
        string $requestFormat = 'application/json'
    ): array {
        $mappings = is_array($webhookConfig['field_mapping'] ?? null) ? $webhookConfig['field_mapping'] : [];
        $enforceValidation = ! empty($webhookConfig['validate_rules']);

        $mappedResult = self::mapIncomingPayload($form, $payload, $mappings, $enforceValidation, true);
        if (! $mappedResult['ok']) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Incoming webhook payload failed business-rule validation.',
                'errors' => $mappedResult['errors'],
            ];
        }

        $result = self::submitForm($form, $mappedResult['data'], [
            'submitter_name' => $mappedResult['data']['full_name']
                ?? $mappedResult['data']['employee_name']
                ?? ('Webhook: ' . ($webhookConfig['name'] ?? 'External System')),
            'submitter_email' => $mappedResult['data']['email'] ?? '',
        ]);

        /** @var FormEntry $entry */
        $entry = $result['entry'];

        self::log($entry, 'incoming_webhook_entry', "Entry created via Incoming Webhook '" . ($webhookConfig['name'] ?? 'Webhook') . "' ({$requestFormat}).", 'success', [
            'webhook_id' => (string) ($webhookConfig['id'] ?? ''),
            'request_format' => $requestFormat,
            'mapped_fields' => array_keys($mappedResult['data']),
        ]);

        return [
            'ok' => true,
            'status' => 201,
            'entry' => $entry->fresh(['form']),
            'mapped_fields' => array_keys($mappedResult['data']),
        ];
    }

    /**
     * Functionality 2: Resume an existing workflow paused at an Incoming Webhook step and update entry fields.
     */
    public static function resumeIncomingWebhook(
        FormEntry $entry,
        array $payload,
        string $requestFormat = 'application/json',
        ?User $actor = null
    ): array {
        $entry->loadMissing('form');
        $step = $entry->currentStepConfig();
        if (! $step || ($step['type'] ?? '') !== 'incoming_webhook' || $entry->workflow_status !== 'waiting_webhook') {
            return [
                'ok' => false,
                'status' => 409,
                'message' => 'This workflow entry is not currently waiting at an Incoming Webhook step.',
            ];
        }

        $mappings = is_array($step['field_mapping'] ?? null) ? $step['field_mapping'] : [];
        $enforceValidation = ! empty($step['validate_rules']);
        $mappedResult = self::mapIncomingPayload($entry->form, $payload, $mappings, $enforceValidation, false);

        if (! $mappedResult['ok']) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Incoming webhook payload failed business-rule validation.',
                'errors' => $mappedResult['errors'],
            ];
        }

        $existingData = is_array($entry->data_json) ? $entry->data_json : [];
        $mergedData = array_merge($existingData, $mappedResult['data']);

        $entry->update([
            'data_json' => $mergedData,
            'workflow_status' => 'in_progress',
        ]);

        self::log($entry, 'incoming_webhook_received', "Incoming Webhook received for '" . ($step['name'] ?? 'Step') . "' ({$requestFormat}). Updated " . count($mappedResult['data']) . ' field(s) and resumed workflow.', 'success', [
            'request_format' => $requestFormat,
            'updated_fields' => array_keys($mappedResult['data']),
        ], $actor, $step);

        $nextRef = (string) ($step['next_step'] ?? 'next');
        $updated = self::advanceWorkflow($entry->fresh(['form']), $nextRef, $actor);

        return [
            'ok' => true,
            'status' => 200,
            'entry' => $updated->fresh(['form']),
            'updated_fields' => array_keys($mappedResult['data']),
        ];
    }

    /**
     * Exports complete form configuration including fields, confirmations, notifications, workflow steps, and incoming webhooks.
     */
    public static function exportFormBundle(HrmsForm $form): array
    {
        return [
            'schema_version' => '1.1',
            'exported_at' => now()->toIso8601String(),
            'form' => [
                'name' => $form->name,
                'slug' => $form->slug,
                'category' => $form->category,
                'description' => $form->description,
                'status' => $form->status,
                'fields_json' => $form->fields(),
                'submission_settings_json' => $form->submissionSettings(),
                'confirmations_json' => $form->confirmations(),
                'notifications_json' => $form->notifications(),
                'workflow_settings_json' => $form->workflowSettings(),
                'incoming_webhooks_json' => $form->incomingWebhooks(),
                'dashboard_display_json' => $form->dashboardDisplay(),
            ],
        ];
    }

    /**
     * Imports a previously exported form JSON bundle (including all incoming webhook configs and workflow steps).
     */
    public static function importFormBundle(HrmsForm $form, array $bundle): HrmsForm
    {
        $src = is_array($bundle['form'] ?? null) ? $bundle['form'] : $bundle;

        $update = [];
        if (is_array($src['fields_json'] ?? null) && count($src['fields_json']) > 0) {
            $update['fields_json'] = $src['fields_json'];
        }
        if (is_array($src['submission_settings_json'] ?? null)) {
            $update['submission_settings_json'] = $src['submission_settings_json'];
        }
        if (is_array($src['confirmations_json'] ?? null)) {
            $update['confirmations_json'] = $src['confirmations_json'];
        }
        if (is_array($src['notifications_json'] ?? null)) {
            $update['notifications_json'] = $src['notifications_json'];
        }
        if (is_array($src['workflow_settings_json'] ?? null)) {
            $update['workflow_settings_json'] = $src['workflow_settings_json'];
        }
        if (is_array($src['incoming_webhooks_json'] ?? null)) {
            $update['incoming_webhooks_json'] = $src['incoming_webhooks_json'];
        }
        if (is_array($src['dashboard_display_json'] ?? null)) {
            $update['dashboard_display_json'] = $src['dashboard_display_json'];
        }

        if (count($update) > 0) {
            $form->update($update);
        }

        return $form->fresh();
    }
}
