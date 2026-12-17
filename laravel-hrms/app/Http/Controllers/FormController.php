<?php

namespace App\Http\Controllers;

use App\Models\FormEntry;
use App\Models\HrmsForm;
use App\Models\Role;
use App\Models\User;
use App\Services\FormWorkflowEngine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

class FormController extends Controller
{
    public function index(): View
    {
        FormWorkflowEngine::ensureSchemaAndDefaults();

        $forms = HrmsForm::withCount('entries')
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get();

        return view('forms.index', compact('forms'));
    }

    public function create(): View
    {
        FormWorkflowEngine::ensureSchemaAndDefaults();

        return view('forms.create');
    }

    public function store(Request $request): RedirectResponse
    {
        FormWorkflowEngine::ensureSchemaAndDefaults();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'category' => ['required', 'in:recruitment,onboarding,hr_request,custom'],
            'description' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', 'in:active,inactive'],
        ]);

        $baseSlug = Str::slug($data['name']) ?: 'form';
        $slug = $baseSlug;
        $i = 2;
        while (HrmsForm::where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . $i++;
        }

        $form = HrmsForm::create([
            'name' => $data['name'],
            'slug' => $slug,
            'category' => $data['category'],
            'description' => $data['description'] ?? '',
            'status' => $data['status'],
            'is_system' => false,
            'created_by' => auth()->id(),
            'fields_json' => [
                ['key' => 'full_name', 'label' => 'Full Name', 'type' => 'text', 'width' => '1/2', 'required' => true, 'options' => '', 'default_value' => ''],
                ['key' => 'email', 'label' => 'Email Address', 'type' => 'email', 'width' => '1/2', 'required' => true, 'options' => '', 'default_value' => ''],
                ['key' => 'notes', 'label' => 'Submission Details', 'type' => 'textarea', 'width' => 'full', 'required' => true, 'options' => '', 'default_value' => ''],
            ],
            'submission_settings_json' => [
                'require_auth' => false,
                'require_mobile_otp' => false,
                'allow_resubmission' => true,
                'max_entries' => null,
                'submit_button_label' => 'Submit Form',
                'save_partial_enabled' => false,
            ],
            'confirmations_json' => [
                [
                    'id' => 'conf_default_' . Str::lower(Str::random(6)),
                    'name' => 'Default Confirmation',
                    'is_default' => true,
                    'is_active' => true,
                    'type' => 'text',
                    'message' => 'Thank you {full_name}! Your {form_name} entry ({entry_code}) has been submitted.',
                    'page_route' => '',
                    'redirect_url' => '',
                    'query_string' => '',
                    'disable_auto_format' => false,
                    'condition' => ['enabled' => false, 'field' => '', 'operator' => 'is', 'value' => ''],
                ],
            ],
            'notifications_json' => [],
            'workflow_settings_json' => [
                'workflow_name' => $data['name'] . ' Workflow',
                'description' => 'Configure automated post-submission steps.',
                'is_active' => true,
                'steps' => [],
            ],
            'dashboard_display_json' => [
                'show_submitter' => true,
                'show_last_updated' => true,
                'displayed_fields' => ['full_name', 'email'],
            ],
        ]);

        return redirect()->route('admin.forms.edit', ['form' => $form, 'tab' => 'submission'])
            ->with('success', "Form '{$form->name}' created. Configure its fields, confirmations, notifications, and workflow steps below.");
    }

    public function edit(HrmsForm $form, Request $request): View
    {
        FormWorkflowEngine::ensureSchemaAndDefaults();

        $tab = $request->query('tab', 'submission');
        if (! in_array($tab, ['submission', 'confirmations', 'notifications', 'workflow', 'webhooks'], true)) {
            $tab = 'submission';
        }

        $roles = Role::orderBy('name')->get(['id', 'name', 'slug']);
        $users = User::where('is_active', true)->orderBy('name')->get(['id', 'name', 'email']);
        $allForms = HrmsForm::where('status', 'active')->orderBy('name')->get(['id', 'name', 'slug', 'fields_json']);

        $stepTypes = FormWorkflowEngine::STEP_TYPES;
        $highlights = FormWorkflowEngine::HIGHLIGHTS;
        $operators = FormWorkflowEngine::CONDITION_OPERATORS;

        return view('forms.edit', compact(
            'form',
            'tab',
            'roles',
            'users',
            'allForms',
            'stepTypes',
            'highlights',
            'operators'
        ));
    }

    /**
     * Module 1: Save Form Fields & Submission Settings
     */
    public function updateSubmission(Request $request, HrmsForm $form): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'category' => ['required', 'in:recruitment,onboarding,hr_request,custom'],
            'description' => ['nullable', 'string', 'max:1000'],
            'status' => ['required', 'in:active,inactive'],
            'fields_json' => ['required', 'string'],
            'submit_button_label' => ['nullable', 'string', 'max:80'],
            'max_entries' => ['nullable', 'integer', 'min:1'],
            'displayed_fields' => ['nullable', 'array'],
        ]);

        $fields = json_decode($data['fields_json'], true);
        if (! is_array($fields) || count($fields) === 0) {
            return back()->withInput()->withErrors(['fields_json' => 'At least one form field is required.']);
        }

        $cleanFields = [];
        foreach ($fields as $idx => $f) {
            $label = trim((string) ($f['label'] ?? ''));
            if ($label === '') {
                continue;
            }
            $key = Str::slug((string) ($f['key'] ?? $label), '_');
            if ($key === '') {
                $key = 'field_' . ($idx + 1);
            }
            $fieldType = in_array($f['type'] ?? 'text', ['text', 'email', 'phone', 'textarea', 'select', 'number', 'date', 'url', 'checkbox', 'file'], true)
                ? (string) $f['type']
                : 'text';
            $isMobileField = in_array($key, ['mobile_number', 'phone'], true) || $fieldType === 'phone';
            $cleanFields[] = [
                'key' => $key,
                'label' => Str::limit($label, 120, ''),
                'type' => $fieldType,
                'width' => FormWorkflowEngine::normalizeFieldWidth($f['width'] ?? null, $fieldType, $isMobileField),
                'required' => ! empty($f['required']),
                'hidden' => ! empty($f['hidden']),
                'allow_prefill' => array_key_exists('allow_prefill', $f) ? ! empty($f['allow_prefill']) : true,
                'param_name' => preg_replace('/[^a-zA-Z0-9_\-]/', '', trim((string) ($f['param_name'] ?? ''))) ?? '',
                'options' => trim((string) ($f['options'] ?? '')),
                'default_value' => trim((string) ($f['default_value'] ?? '')),
            ];
        }

        $form->update([
            'name' => $data['name'],
            'category' => $data['category'],
            'description' => $data['description'] ?? '',
            'status' => $data['status'],
            'fields_json' => $cleanFields,
            'submission_settings_json' => [
                'require_auth' => $request->boolean('require_auth'),
                'require_mobile_otp' => $request->boolean('require_mobile_otp'),
                'allow_resubmission' => $request->boolean('allow_resubmission'),
                'save_partial_enabled' => $request->boolean('save_partial_enabled'),
                'allow_query_prefill' => $request->boolean('allow_query_prefill', true),
                'max_entries' => $data['max_entries'] ?? null,
                'submit_button_label' => trim((string) ($data['submit_button_label'] ?? 'Submit Form')) ?: 'Submit Form',
            ],
            'dashboard_display_json' => [
                'show_submitter' => $request->boolean('show_submitter', true),
                'show_last_updated' => $request->boolean('show_last_updated', true),
                'displayed_fields' => array_values((array) ($data['displayed_fields'] ?? [])),
            ],
        ]);

        return redirect()->route('admin.forms.edit', ['form' => $form, 'tab' => 'submission'])
            ->with('success', 'Form fields and submission settings saved.');
    }

    /**
     * Module 2A: Save Multiple Confirmations & Conditional Rules
     */
    public function updateConfirmations(Request $request, HrmsForm $form): RedirectResponse
    {
        $raw = json_decode((string) $request->input('confirmations_json', '[]'), true);
        if (! is_array($raw)) {
            return back()->withErrors(['confirmations_json' => 'Invalid confirmations payload.']);
        }

        $clean = [];
        $hasDefault = false;
        foreach ($raw as $idx => $item) {
            if (! is_array($item)) {
                continue;
            }
            $isDefault = ! empty($item['is_default']);
            if ($isDefault) {
                $hasDefault = true;
            }
            $clean[] = [
                'id' => trim((string) ($item['id'] ?? '')) ?: ('conf_' . ($idx + 1) . '_' . Str::lower(Str::random(4))),
                'name' => trim((string) ($item['name'] ?? 'Confirmation ' . ($idx + 1))),
                'is_default' => $isDefault,
                'is_active' => array_key_exists('is_active', $item) ? (bool) $item['is_active'] : true,
                'type' => in_array($item['type'] ?? 'text', ['text', 'page', 'redirect'], true) ? $item['type'] : 'text',
                'message' => (string) ($item['message'] ?? ''),
                'page_route' => trim((string) ($item['page_route'] ?? '')),
                'redirect_url' => trim((string) ($item['redirect_url'] ?? '')),
                'query_string' => trim((string) ($item['query_string'] ?? '')),
                'disable_auto_format' => ! empty($item['disable_auto_format']),
                'condition' => [
                    'enabled' => ! empty($item['condition']['enabled']),
                    'field' => trim((string) ($item['condition']['field'] ?? '')),
                    'operator' => (string) ($item['condition']['operator'] ?? 'is'),
                    'value' => trim((string) ($item['condition']['value'] ?? '')),
                ],
            ];
        }

        if (! $hasDefault && count($clean) > 0) {
            $clean[0]['is_default'] = true;
        }

        $form->update(['confirmations_json' => $clean]);

        return redirect()->route('admin.forms.edit', ['form' => $form, 'tab' => 'confirmations'])
            ->with('success', 'Form confirmation rules saved (' . count($clean) . ' configured).');
    }

    /**
     * Module 2B: Save Multiple Instant Notification Rules
     */
    public function updateNotifications(Request $request, HrmsForm $form): RedirectResponse
    {
        $raw = json_decode((string) $request->input('notifications_json', '[]'), true);
        if (! is_array($raw)) {
            return back()->withErrors(['notifications_json' => 'Invalid notifications payload.']);
        }

        $clean = [];
        foreach ($raw as $idx => $item) {
            if (! is_array($item)) {
                continue;
            }
            $clean[] = [
                'id' => trim((string) ($item['id'] ?? '')) ?: ('notif_' . ($idx + 1) . '_' . Str::lower(Str::random(4))),
                'name' => trim((string) ($item['name'] ?? 'Notification ' . ($idx + 1))),
                'is_active' => array_key_exists('is_active', $item) ? (bool) $item['is_active'] : true,
                'event' => in_array($item['event'] ?? 'form_submitted', ['form_submitted', 'workflow_completed', 'entry_updated'], true)
                    ? $item['event']
                    : 'form_submitted',
                'send_to_type' => in_array($item['send_to_type'] ?? 'email', ['email', 'field', 'role'], true)
                    ? $item['send_to_type']
                    : 'email',
                'send_to_email' => trim((string) ($item['send_to_email'] ?? '')),
                'send_to_field' => trim((string) ($item['send_to_field'] ?? '')),
                'send_to_role' => trim((string) ($item['send_to_role'] ?? '')),
                'from_name' => trim((string) ($item['from_name'] ?? '')),
                'from_email' => trim((string) ($item['from_email'] ?? '')),
                'reply_to' => trim((string) ($item['reply_to'] ?? '')),
                'cc' => trim((string) ($item['cc'] ?? '')),
                'bcc' => trim((string) ($item['bcc'] ?? '')),
                'subject' => trim((string) ($item['subject'] ?? '')),
                'message' => (string) ($item['message'] ?? ''),
                'attach_files' => ! empty($item['attach_files']),
                'disable_auto_format' => ! empty($item['disable_auto_format']),
                'condition' => [
                    'enabled' => ! empty($item['condition']['enabled']),
                    'field' => trim((string) ($item['condition']['field'] ?? '')),
                    'operator' => (string) ($item['condition']['operator'] ?? 'is'),
                    'value' => trim((string) ($item['condition']['value'] ?? '')),
                ],
            ];
        }

        $form->update(['notifications_json' => $clean]);

        return redirect()->route('admin.forms.edit', ['form' => $form, 'tab' => 'notifications'])
            ->with('success', 'Form notification rules saved (' . count($clean) . ' configured).');
    }

    /**
     * Module 3: Save Gravity Flow-Style Multi-Step Workflow Configuration
     */
    public function updateWorkflow(Request $request, HrmsForm $form): RedirectResponse
    {
        $workflowName = trim((string) $request->input('workflow_name', $form->name . ' Workflow'));
        $workflowDescription = trim((string) $request->input('workflow_description', ''));
        $isActive = $request->boolean('workflow_is_active', true);

        $rawSteps = json_decode((string) $request->input('workflow_steps_json', '[]'), true);
        if (! is_array($rawSteps)) {
            return back()->withErrors(['workflow_steps_json' => 'Invalid workflow steps payload.']);
        }

        $cleanSteps = [];
        foreach ($rawSteps as $idx => $step) {
            if (! is_array($step)) {
                continue;
            }
            $type = array_key_exists((string) ($step['type'] ?? ''), FormWorkflowEngine::STEP_TYPES)
                ? (string) $step['type']
                : 'approval';
            $step['id'] = trim((string) ($step['id'] ?? '')) ?: ('step_' . ($idx + 1) . '_' . Str::lower(Str::random(4)));
            $step['name'] = trim((string) ($step['name'] ?? '')) ?: ('Step ' . ($idx + 1));
            $step['description'] = trim((string) ($step['description'] ?? ''));
            $step['type'] = $type;
            $step['highlight'] = array_key_exists((string) ($step['highlight'] ?? 'none'), FormWorkflowEngine::HIGHLIGHTS)
                ? (string) $step['highlight']
                : 'none';
            $step['is_active'] = array_key_exists('is_active', $step) ? (bool) $step['is_active'] : true;

            if ($type === 'incoming_webhook') {
                $step['webhook_name'] = trim((string) ($step['webhook_name'] ?? '')) ?: $step['name'];
                $step['api_key'] = trim((string) ($step['api_key'] ?? '')) ?: ('whk_' . bin2hex(random_bytes(12)));
                $step['api_secret'] = trim((string) ($step['api_secret'] ?? '')) ?: ('whs_' . bin2hex(random_bytes(18)));
                $step['require_https'] = ! empty($step['require_https']);
                $step['validate_rules'] = ! empty($step['validate_rules']);
                $step['field_mapping'] = is_array($step['field_mapping'] ?? null) ? array_values($step['field_mapping']) : [];
            }

            $cleanSteps[] = $step;
        }

        $form->update([
            'workflow_settings_json' => [
                'workflow_name' => $workflowName ?: ($form->name . ' Workflow'),
                'description' => $workflowDescription,
                'is_active' => $isActive,
                'steps' => $cleanSteps,
            ],
        ]);

        return redirect()->route('admin.forms.edit', ['form' => $form, 'tab' => 'workflow'])
            ->with('success', 'Workflow configuration saved (' . count($cleanSteps) . ' steps).');
    }

    /**
     * Save multiple Incoming Webhook entry-creation endpoints for external systems.
     */
    public function updateIncomingWebhooks(Request $request, HrmsForm $form): RedirectResponse
    {
        $raw = json_decode((string) $request->input('incoming_webhooks_json', '[]'), true);
        if (! is_array($raw)) {
            return back()->withErrors(['incoming_webhooks_json' => 'Invalid incoming webhooks payload.']);
        }

        $clean = [];
        foreach ($raw as $idx => $item) {
            if (! is_array($item)) {
                continue;
            }
            $id = trim((string) ($item['id'] ?? ''));
            if ($id === '' || ! preg_match('/^[a-zA-Z0-9_\-]+$/', $id)) {
                $id = 'wh_' . Str::lower(Str::random(10));
            }
            $clean[] = [
                'id' => $id,
                'name' => trim((string) ($item['name'] ?? '')) ?: ('Incoming Webhook ' . ($idx + 1)),
                'is_active' => array_key_exists('is_active', $item) ? (bool) $item['is_active'] : true,
                'api_key' => trim((string) ($item['api_key'] ?? '')) ?: ('whk_' . bin2hex(random_bytes(12))),
                'api_secret' => trim((string) ($item['api_secret'] ?? '')) ?: ('whs_' . bin2hex(random_bytes(18))),
                'require_https' => ! empty($item['require_https']),
                'validate_rules' => ! empty($item['validate_rules']),
                'api_version' => in_array($item['api_version'] ?? 'rest', ['rest', 'v1', 'v2'], true) ? $item['api_version'] : 'rest',
                'field_mapping' => is_array($item['field_mapping'] ?? null) ? array_values($item['field_mapping']) : [],
            ];
        }

        $form->update(['incoming_webhooks_json' => $clean]);

        return redirect()->route('admin.forms.edit', ['form' => $form, 'tab' => 'webhooks'])
            ->with('success', 'Incoming webhook endpoints saved (' . count($clean) . ' configured).');
    }

    /**
     * Export complete form configuration (fields, confirmations, notifications, workflow steps, and incoming webhooks) as JSON.
     */
    public function exportJson(HrmsForm $form): Response
    {
        FormWorkflowEngine::ensureSchemaAndDefaults();
        $bundle = FormWorkflowEngine::exportFormBundle($form);
        $json = json_encode($bundle, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        return response($json ?: '{}', 200, [
            'Content-Type' => 'application/json',
            'Content-Disposition' => 'attachment; filename="' . $form->slug . '-workflow-export.json"',
        ]);
    }

    /**
     * Import a previously exported form JSON bundle (including incoming webhooks & workflow steps).
     */
    public function importJson(Request $request, HrmsForm $form): RedirectResponse
    {
        FormWorkflowEngine::ensureSchemaAndDefaults();

        $rawJson = '';
        if ($request->hasFile('import_file')) {
            $request->validate(['import_file' => ['file', 'max:2048']]);
            $rawJson = (string) file_get_contents($request->file('import_file')->getRealPath());
        } else {
            $rawJson = (string) $request->input('import_json', '');
        }

        $decoded = json_decode($rawJson, true);
        if (! is_array($decoded)) {
            return back()->withErrors(['import_file' => 'Invalid JSON file. Please upload a valid exported form bundle.']);
        }

        FormWorkflowEngine::importFormBundle($form, $decoded);

        return redirect()->route('admin.forms.edit', ['form' => $form, 'tab' => 'workflow'])
            ->with('success', 'Form configuration, workflow steps, and incoming webhooks imported successfully.');
    }

    public function destroy(HrmsForm $form): RedirectResponse
    {
        if ($form->is_system) {
            return back()->withErrors(['form' => 'System HRMS forms cannot be deleted, but you can customize or disable their steps.']);
        }

        $name = $form->name;
        $form->delete();

        return redirect()->route('admin.forms.index')->with('success', "Form '{$name}' deleted.");
    }

    /**
     * Public or Authenticated Form Submission View (also handles Form Submission Connector prefill).
     */
    public function showPublic(HrmsForm $form, Request $request): View|RedirectResponse
    {
        FormWorkflowEngine::ensureSchemaAndDefaults();
        abort_unless($form->status === 'active', 404);

        $settings = $form->submissionSettings();
        if (! empty($settings['require_auth']) && ! auth()->check()) {
            return redirect()->route('login');
        }

        $prefill = [];
        $parentEntry = null;
        if ($request->filled('parent_entry')) {
            $parentEntry = FormEntry::with('form')
                ->where('entry_code', strtoupper(trim((string) $request->query('parent_entry'))))
                ->first();
            if ($parentEntry) {
                $parentStep = $parentEntry->currentStepConfig();
                $parentData = is_array($parentEntry->data_json) ? $parentEntry->data_json : [];
                foreach ((array) ($parentStep['field_mappings'] ?? []) as $map) {
                    $src = (string) ($map['source'] ?? '');
                    $tgt = (string) ($map['target'] ?? '');
                    if ($src !== '' && $tgt !== '' && array_key_exists($src, $parentData)) {
                        $prefill[$tgt] = $parentData[$src];
                    }
                }
                foreach ((array) ($parentStep['default_values'] ?? []) as $k => $v) {
                    if (! isset($prefill[$k])) {
                        $prefill[$k] = $v;
                    }
                }
            }
        }

        $prefill = FormWorkflowEngine::resolveQueryPrefillValues($form, $request, $prefill);

        return view('forms.submit', compact('form', 'prefill', 'parentEntry'));
    }

    /**
     * Handles live form submission and executes Confirmations, Notifications, and Workflow Engine.
     */
    public function submitPublic(HrmsForm $form, Request $request): View|RedirectResponse
    {
        FormWorkflowEngine::ensureSchemaAndDefaults();
        abort_unless($form->status === 'active', 404);

        $settings = $form->submissionSettings();
        if (! empty($settings['require_auth']) && ! auth()->check()) {
            return redirect()->route('login');
        }
        if (! empty($settings['max_entries']) && $form->entries()->count() >= (int) $settings['max_entries']) {
            return back()->withErrors(['form' => 'This form has reached its maximum entry limit.']);
        }

        $rules = [];
        $messages = [];
        foreach ($form->fields() as $field) {
            $key = (string) ($field['key'] ?? '');
            if ($key === '') {
                continue;
            }
            $label = (string) ($field['label'] ?? $key);
            $isHidden = ! empty($field['hidden']);
            if ($isHidden) {
                $rules['fields.' . $key] = ['nullable', 'string', 'max:2000'];
                continue;
            }

            $fieldRules = [! empty($field['required']) ? 'required' : 'nullable'];
            if (($field['type'] ?? '') === 'email') {
                $fieldRules[] = 'email';
            } elseif (($field['type'] ?? '') === 'url') {
                $fieldRules[] = 'url';
            } elseif (($field['type'] ?? '') === 'number') {
                $fieldRules[] = 'numeric';
            } elseif (($field['type'] ?? '') === 'file') {
                $allowedExt = FormWorkflowEngine::allowedFileExtensionsForField($field);
                $fieldRules[] = 'file';
                $fieldRules[] = 'mimes:' . implode(',', $allowedExt);
                $fieldRules[] = 'max:10240';
                $messages['fields.' . $key . '.mimes'] = "{$label} must be an allowed file type (" . implode(', ', $allowedExt) . ').';
                $messages['fields.' . $key . '.max'] = "{$label} may not be larger than 10 MB.";
            }
            $rules['fields.' . $key] = $fieldRules;
        }

        $validated = $request->validate($rules, $messages);
        $submittedData = [];
        $rawFields = (array) ($validated['fields'] ?? []);
        foreach ($form->fields() as $field) {
            $key = (string) ($field['key'] ?? '');
            if ($key === '') {
                continue;
            }
            if (($field['type'] ?? '') === 'file') {
                if ($request->hasFile("fields.{$key}")) {
                    $submittedData[$key] = FormWorkflowEngine::storeUploadedFormFile($request->file("fields.{$key}"), $form->id);
                } else {
                    $submittedData[$key] = '';
                }
            } else {
                $submittedData[$key] = $rawFields[$key] ?? '';
            }
        }

        $parentEntryId = null;
        if ($request->filled('parent_entry_code')) {
            $parentEntryId = FormEntry::where('entry_code', strtoupper(trim((string) $request->input('parent_entry_code'))))
                ->value('id');
        }

        $result = FormWorkflowEngine::submitForm($form, $submittedData, [
            'user' => auth()->user(),
            'parent_entry_id' => $parentEntryId,
        ]);

        $entry = $result['entry'];
        $confirmation = $result['confirmation'];

        if (($confirmation['type'] ?? 'text') === 'redirect' && ! empty($confirmation['redirect_url'])) {
            $url = (string) $confirmation['redirect_url'];
            if (preg_match('#^https?://#i', $url)) {
                return redirect()->away($url);
            }
        }

        if (($confirmation['type'] ?? 'text') === 'page' && ! empty($confirmation['page_route'])) {
            $route = (string) $confirmation['page_route'];
            if ($route === 'careers.index') {
                return redirect()->route('careers.index')->with('success', $confirmation['message']);
            }
            if ($route === 'admin.workflows.show' && auth()->check()) {
                return redirect()->route('admin.workflows.show', $entry)->with('success', $confirmation['message']);
            }
        }

        return view('forms.confirmation', compact('form', 'entry', 'confirmation'));
    }
}
