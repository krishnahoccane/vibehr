@extends('layouts.admin')

@section('title', $form->name . ' Settings — ' . $branding['company_name'])
@section('breadcrumb', $branding['company_name'] . ' / Forms / ' . $form->name . ' / Settings')

@section('header_actions')
    <a href="{{ route('admin.forms.export', $form) }}" class="px-3 py-1.5 border border-slate-300 bg-white text-xs font-medium text-slate-700 rounded-md hover:bg-slate-50 whitespace-nowrap">Export JSON</a>
    @if(auth()->user()->hasPermission('forms.manage'))
        <form method="POST" action="{{ route('admin.forms.import', $form) }}" enctype="multipart/form-data" class="inline-flex items-center">
            @csrf
            <label class="px-3 py-1.5 border border-slate-300 bg-white text-xs font-medium text-slate-700 rounded-md hover:bg-slate-50 cursor-pointer whitespace-nowrap">
                Import JSON
                <input type="file" name="import_file" accept=".json,application/json" class="hidden" onchange="this.form.submit()">
            </label>
        </form>
    @endif
    <a href="{{ route('forms.public.show', $form) }}" target="_blank" class="px-3 py-1.5 border border-slate-300 bg-white text-xs font-medium text-slate-700 rounded-md hover:bg-slate-50 whitespace-nowrap">Open Live Form &rarr;</a>
    <a href="{{ route('admin.forms.index') }}" class="text-xs font-medium text-slate-600 hover:text-slate-900 whitespace-nowrap">&larr; All Forms</a>
@endsection

@section('content')
@php
    $canManage = auth()->user()->hasPermission('forms.manage');
    $sub = $form->submissionSettings();
    $display = $form->dashboardDisplay();
    $wf = $form->workflowSettings();
    $incomingWebhooks = $form->incomingWebhooks();
    $mergeTagsList = collect($form->fields())->pluck('key')->map(fn ($k) => '{' . $k . '}')->merge([
        '{entry_code}', '{form_name}', '{company_name}', '{submitter_name}', '{submitter_email}', '{status}', '{submitted_at}', '{tracking_code}'
    ])->unique()->values()->all();
@endphp

<div class="space-y-6">
    <div>
        <h1 class="font-display text-2xl font-bold tracking-tight text-slate-900">{{ $form->name }} — Settings &amp; Workflow</h1>
        <p class="text-sm text-slate-500 mt-1">Manage Form Submission Settings, Confirmations &amp; Notifications, Multi-Step Workflows, and Incoming Webhooks (Export/Import preserves all webhook configs).</p>
    </div>

    {{-- Tab Navigation --}}
    <div class="flex flex-wrap items-center gap-1 border-b border-slate-200">
        @php
            $tabs = [
                'submission' => '1. Form & Submission Settings',
                'confirmations' => '2. Confirmations (' . count($form->confirmations()) . ')',
                'notifications' => '3. Notifications (' . count($form->notifications()) . ')',
                'workflow' => '4. Workflow Steps (' . count($form->workflowSteps()) . ')',
                'webhooks' => '5. Incoming Webhooks (' . count($incomingWebhooks) . ')',
            ];
        @endphp
        @foreach($tabs as $tKey => $tLabel)
            <a href="{{ route('admin.forms.edit', ['form' => $form, 'tab' => $tKey]) }}"
               class="px-4 py-2.5 text-sm font-medium border-b-2 -mb-px transition-colors whitespace-nowrap {{ $tab === $tKey ? 'border-slate-900 text-slate-900' : 'border-transparent text-slate-500 hover:text-slate-800' }}">
                {{ $tLabel }}
            </a>
        @endforeach
    </div>

    {{-- Merge Tag Reference Bar --}}
    <div class="rounded-md border border-slate-200 bg-slate-50 px-4 py-2.5 text-xs text-slate-600 flex flex-wrap items-center gap-1.5">
        <span class="font-semibold text-slate-700 mr-1">Available Merge Tags:</span>
        @foreach($mergeTagsList as $tag)
            <code class="px-1.5 py-0.5 bg-white border border-slate-200 rounded font-mono text-[11px] text-slate-800">{{ $tag }}</code>
        @endforeach
    </div>

    {{-- ===================================================================== --}}
    {{-- TAB 1: FORM FIELDS & SUBMISSION SETTINGS --}}
    {{-- ===================================================================== --}}
    @if($tab === 'submission')
        <form method="POST" action="{{ route('admin.forms.settings.submission', $form) }}" id="form-submission-settings" class="bg-white border border-slate-200 rounded-lg p-6 space-y-6">
            @csrf
            <input type="hidden" name="fields_json" id="fields-json-input" value="{{ json_encode($form->fields()) }}">

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="md:col-span-2">
                    <label class="block text-xs font-medium text-slate-700 mb-1">Form Name</label>
                    <input type="text" name="name" value="{{ old('name', $form->name) }}" required {{ !$canManage ? 'readonly' : '' }} class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Status</label>
                    <select name="status" {{ !$canManage ? 'disabled' : '' }} class="w-full px-3 py-2 border border-slate-300 bg-white rounded-md text-sm">
                        <option value="active" {{ $form->status === 'active' ? 'selected' : '' }}>Active</option>
                        <option value="inactive" {{ $form->status === 'inactive' ? 'selected' : '' }}>Inactive</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Category</label>
                    <select name="category" {{ !$canManage ? 'disabled' : '' }} class="w-full px-3 py-2 border border-slate-300 bg-white rounded-md text-sm">
                        <option value="recruitment" {{ $form->category === 'recruitment' ? 'selected' : '' }}>Recruitment</option>
                        <option value="onboarding" {{ $form->category === 'onboarding' ? 'selected' : '' }}>Onboarding</option>
                        <option value="hr_request" {{ $form->category === 'hr_request' ? 'selected' : '' }}>HR Request</option>
                        <option value="custom" {{ $form->category === 'custom' ? 'selected' : '' }}>Custom</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Submit Button Label</label>
                    <input type="text" name="submit_button_label" value="{{ old('submit_button_label', $sub['submit_button_label']) }}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
                </div>
                <div>
                    <label class="block text-xs font-medium text-slate-700 mb-1">Max Entries (blank = unlimited)</label>
                    <input type="number" name="max_entries" min="1" value="{{ old('max_entries', $sub['max_entries']) }}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono">
                </div>
            </div>

            <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Description</label>
                <textarea name="description" rows="2" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">{{ old('description', $form->description) }}</textarea>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 pt-2 border-t border-slate-200">
                <label class="flex items-center gap-2 text-xs text-slate-700">
                    <input type="checkbox" name="require_auth" value="1" {{ !empty($sub['require_auth']) ? 'checked' : '' }} class="rounded border-slate-300">
                    Require Login to Submit
                </label>
                <label class="flex items-center gap-2 text-xs text-slate-700">
                    <input type="checkbox" name="require_mobile_otp" value="1" {{ !empty($sub['require_mobile_otp']) ? 'checked' : '' }} class="rounded border-slate-300">
                    Require Mobile OTP
                </label>
                <label class="flex items-center gap-2 text-xs text-slate-700">
                    <input type="checkbox" name="allow_resubmission" value="1" {{ !empty($sub['allow_resubmission']) ? 'checked' : '' }} class="rounded border-slate-300">
                    Allow Resubmission
                </label>
                <label class="flex items-center gap-2 text-xs text-slate-700">
                    <input type="checkbox" name="save_partial_enabled" value="1" {{ !empty($sub['save_partial_enabled']) ? 'checked' : '' }} class="rounded border-slate-300">
                    Save &amp; Continue Drafts
                </label>
                <label class="flex items-center gap-2 text-xs font-medium text-blue-800 bg-blue-50/70 border border-blue-200 rounded px-2.5 py-1.5">
                    <input type="hidden" name="allow_query_prefill" value="0">
                    <input type="checkbox" name="allow_query_prefill" value="1" {{ (!array_key_exists('allow_query_prefill', $sub) || !empty($sub['allow_query_prefill'])) ? 'checked' : '' }} class="rounded border-slate-300">
                    URL Query Prefill
                </label>
            </div>

            @php
                $sampleQueryPairs = collect($form->fields())
                    ->filter(fn ($fld) => ($fld['type'] ?? 'text') !== 'file')
                    ->take(3)
                    ->map(function ($fld) {
                        $p = trim((string) ($fld['param_name'] ?? '')) ?: (string) ($fld['key'] ?? '');
                        return $p !== '' ? ($p . '=value') : '';
                    })
                    ->filter()
                    ->implode('&');
                $samplePrefillUrl = route('forms.public.show', $form) . ($sampleQueryPairs !== '' ? ('?' . $sampleQueryPairs) : '');
            @endphp
            <div class="rounded-md border border-blue-200 bg-blue-50/60 px-4 py-3 text-xs text-blue-900 space-y-1">
                <div class="font-semibold">URL Query Parameter Prefill &amp; Hidden Frontend Fields</div>
                <p>Any form field (visible or hidden on frontend) can be prefilled automatically from URL query parameters using its Field Key or custom Query Param name:</p>
                <div class="font-mono text-[11px] bg-white border border-blue-200 rounded px-2.5 py-1.5 text-slate-800 break-all select-all">{{ $samplePrefillUrl }}</div>
            </div>

            {{-- Form Fields Builder --}}
            <div class="pt-4 border-t border-slate-200 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="font-display text-sm font-semibold text-slate-900">Form Fields</h2>
                        <p class="text-[11px] text-slate-500">Drag fields by the grip handle to arrange order, and choose each field's width (Full, 1/2, 1/3, or 1/4).</p>
                    </div>
                    @if($canManage)
                        <button type="button" id="btn-add-field" class="px-3 py-1.5 border border-slate-300 bg-white hover:bg-slate-50 text-xs font-medium rounded-md">+ Add Field</button>
                    @endif
                </div>
                <div id="fields-editor-list" class="space-y-2.5"></div>
                <div class="rounded-md border border-slate-200 bg-slate-50/70 p-3 space-y-2">
                    <div class="flex items-center justify-between text-[11px]">
                        <span class="font-semibold uppercase tracking-wide text-slate-500">Live Layout Preview (Visible Fields)</span>
                        <span class="text-slate-400">12-column responsive grid</span>
                    </div>
                    <div id="fields-layout-preview" class="grid grid-cols-1 md:grid-cols-12 gap-2"></div>
                </div>
            </div>

            {{-- Workflow Status Page Display Configuration --}}
            <div class="pt-4 border-t border-slate-200 space-y-3">
                <h2 class="font-display text-sm font-semibold text-slate-900">Workflow Dashboard Display Settings</h2>
                <div class="flex flex-wrap items-center gap-6 text-xs text-slate-700">
                    <label class="inline-flex items-center gap-2">
                        <input type="checkbox" name="show_submitter" value="1" {{ !empty($display['show_submitter']) ? 'checked' : '' }} class="rounded border-slate-300">
                        Show Submitter Column
                    </label>
                    <label class="inline-flex items-center gap-2">
                        <input type="checkbox" name="show_last_updated" value="1" {{ !empty($display['show_last_updated']) ? 'checked' : '' }} class="rounded border-slate-300">
                        Show Last Updated Date
                    </label>
                </div>
                <div class="flex flex-wrap items-center gap-3 pt-1">
                    <span class="text-xs font-medium text-slate-600">Displayed Fields in Status Table:</span>
                    @foreach($form->fields() as $f)
                        <label class="inline-flex items-center gap-1.5 text-xs text-slate-700">
                            <input type="checkbox" name="displayed_fields[]" value="{{ $f['key'] }}" {{ in_array($f['key'], (array) ($display['displayed_fields'] ?? []), true) ? 'checked' : '' }} class="rounded border-slate-300">
                            {{ $f['label'] }}
                        </label>
                    @endforeach
                </div>
            </div>

            @if($canManage)
                <div class="flex justify-end pt-4 border-t border-slate-200">
                    <button type="submit" class="px-5 py-2 hrms-accent-bg text-white text-sm font-medium rounded-md hover:opacity-95">Save Form &amp; Submission Settings</button>
                </div>
            @endif
        </form>

        <script>
        (function(){
            const input = document.getElementById('fields-json-input');
            const list = document.getElementById('fields-editor-list');
            const layoutPreview = document.getElementById('fields-layout-preview');
            const addBtn = document.getElementById('btn-add-field');
            let fields = JSON.parse(input.value || '[]');
            let dragFromIdx = null;
            const esc = v => String(v ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
            const slug = v => String(v ?? '').toLowerCase().replace(/[^a-z0-9]+/g,'_').replace(/^_+|_+$/g,'');
            const validWidths = ['full', '1/2', '1/3', '1/4'];
            const widthLabels = { 'full': 'Full Width (1/1)', '1/2': '1/2 Width', '1/3': '1/3 Width', '1/4': '1/4 Width' };
            const widthClasses = { 'full': 'md:col-span-12', '1/2': 'md:col-span-6', '1/3': 'md:col-span-4', '1/4': 'md:col-span-3' };
            function resolveWidth(f){
                if (f && validWidths.includes(f.width)) return f.width;
                const isMob = f && (f.key === 'mobile_number' || f.key === 'phone' || f.type === 'phone');
                return (f && (f.type === 'textarea' || f.type === 'file' || isMob)) ? 'full' : '1/2';
            }
            fields = fields.map(f => ({ ...f, width: resolveWidth(f) }));
            function renderLayoutPreview(){
                if (!layoutPreview) return;
                const visible = fields.filter(f => !f.hidden);
                if (visible.length === 0) {
                    layoutPreview.innerHTML = '<div class="md:col-span-12 text-xs text-slate-400 italic py-2">All fields are hidden on the frontend.</div>';
                    return;
                }
                layoutPreview.innerHTML = visible.map(f => {
                    const w = resolveWidth(f);
                    return `<div class="${widthClasses[w] || 'md:col-span-6'} bg-white border border-slate-200 rounded px-2.5 py-1.5 flex items-center justify-between gap-2 text-[11px]">
                        <span class="font-medium text-slate-800 truncate">${esc(f.label || f.key)}${f.required ? ' <span class="text-red-500">*</span>' : ''}</span>
                        <span class="font-mono text-[10px] text-slate-400 shrink-0">${esc(w === 'full' ? '1/1' : w)}</span>
                    </div>`;
                }).join('');
            }
            function sync(){ input.value = JSON.stringify(fields); renderLayoutPreview(); }
            const typeLabels = {text:'text',email:'email',phone:'phone',textarea:'textarea',select:'select',number:'number',date:'date',url:'url',checkbox:'checkbox',file:'file (File Upload)'};
            function render(){
                list.innerHTML = fields.map((f, i) => {
                    const isFile = f.type === 'file';
                    const isHidden = Boolean(f.hidden);
                    const allowPrefill = f.allow_prefill === undefined ? true : Boolean(f.allow_prefill);
                    const w = resolveWidth(f);
                    const optLabel = isFile ? 'Allowed File Types (comma sep, optional)' : 'Options (comma-sep for select)';
                    const optPlaceholder = isFile ? 'pdf, doc, docx, png, jpg' : 'Opt 1, Opt 2';
                    return `
                    <div class="border ${isHidden ? 'border-amber-300 bg-amber-50/40' : 'border-slate-200 bg-slate-50/50'} rounded-md p-3 space-y-2.5 transition-colors" data-idx="${i}">
                        <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-slate-200/70">
                            <div class="flex items-center gap-2">
                                <span data-drag-handle="1" title="Drag to reorder field" class="inline-flex items-center justify-center px-1.5 py-1 rounded border border-slate-300 bg-white text-slate-500 hover:text-slate-800 cursor-grab active:cursor-grabbing select-none font-mono text-xs">&#8942;&#8942;</span>
                                <span class="font-mono text-[11px] font-semibold text-slate-500">#${String(i + 1).padStart(2, '0')}</span>
                                <span class="text-xs font-semibold text-slate-800">${esc(f.label || 'Untitled Field')}</span>
                                ${isHidden ? '<span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-semibold">Hidden on Frontend</span>' : ''}
                            </div>
                            <div class="flex items-center gap-1.5">
                                <button type="button" data-act="up" ${i === 0 ? 'disabled' : ''} title="Move Up" class="px-2 py-0.5 text-[11px] border border-slate-300 bg-white rounded text-slate-600 hover:bg-slate-100 disabled:opacity-35">&uarr;</button>
                                <button type="button" data-act="down" ${i === fields.length - 1 ? 'disabled' : ''} title="Move Down" class="px-2 py-0.5 text-[11px] border border-slate-300 bg-white rounded text-slate-600 hover:bg-slate-100 disabled:opacity-35">&darr;</button>
                                <button type="button" data-act="rm" class="px-2 py-0.5 text-[11px] border border-red-200 text-red-700 bg-white rounded hover:bg-red-50">Del</button>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-12 gap-2.5 items-center">
                            <div class="md:col-span-3">
                                <label class="block text-[10px] text-slate-500">Field Label</label>
                                <input type="text" data-k="label" value="${esc(f.label)}" class="w-full px-2 py-1 border border-slate-300 bg-white rounded text-xs">
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-[10px] text-slate-500">Field Key</label>
                                <input type="text" data-k="key" value="${esc(f.key)}" class="w-full px-2 py-1 border border-slate-300 bg-white rounded text-xs font-mono">
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-[10px] text-slate-500">Type</label>
                                <select data-k="type" class="w-full px-2 py-1 border border-slate-300 bg-white rounded text-xs">
                                    ${['text','email','phone','textarea','select','number','date','url','checkbox','file'].map(t => `<option value="${t}" ${f.type===t?'selected':''}>${typeLabels[t] || t}</option>`).join('')}
                                </select>
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-[10px] text-slate-500">Field Size</label>
                                <select data-k="width" class="w-full px-2 py-1 border border-slate-300 bg-white rounded text-xs">
                                    ${validWidths.map(opt => `<option value="${opt}" ${w===opt?'selected':''}>${widthLabels[opt]}</option>`).join('')}
                                </select>
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-[10px] text-slate-500">${optLabel}</label>
                                <input type="text" data-k="options" value="${esc(f.options || '')}" placeholder="${optPlaceholder}" class="w-full px-2 py-1 border border-slate-300 bg-white rounded text-xs">
                            </div>
                            <div class="md:col-span-1 flex items-center justify-end pt-3">
                                <label class="inline-flex items-center gap-1 text-[11px]" title="Required on submission"><input type="checkbox" data-k="required" ${f.required?'checked':''}> Req</label>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-12 gap-2.5 items-center pt-2 border-t border-slate-200/70">
                            <div class="md:col-span-4">
                                <label class="block text-[10px] text-slate-500">Default Value (static or fallback)</label>
                                <input type="text" data-k="default_value" value="${esc(f.default_value || '')}" placeholder="Optional default value" class="w-full px-2 py-1 border border-slate-300 bg-white rounded text-xs">
                            </div>
                            <div class="md:col-span-4">
                                <label class="block text-[10px] text-slate-500">URL Query Param (optional, defaults to ?${esc(f.key)})</label>
                                <input type="text" data-k="param_name" value="${esc(f.param_name || '')}" placeholder="${esc(f.key)}" class="w-full px-2 py-1 border border-slate-300 bg-white rounded text-xs font-mono">
                            </div>
                            <div class="md:col-span-4 flex flex-wrap items-center justify-end gap-3 pt-3">
                                <label class="inline-flex items-center gap-1.5 text-[11px] font-medium ${isHidden ? 'text-amber-800' : 'text-slate-700'} cursor-pointer">
                                    <input type="checkbox" data-k="hidden" ${isHidden?'checked':''}> Hide on Frontend
                                </label>
                                <label class="inline-flex items-center gap-1.5 text-[11px] text-slate-700 cursor-pointer">
                                    <input type="checkbox" data-k="allow_prefill" ${allowPrefill?'checked':''}> Query Prefill
                                </label>
                            </div>
                        </div>
                    </div>
                `;
                }).join('');
                sync();
            }
            list.addEventListener('mousedown', e => {
                const handle = e.target.closest('[data-drag-handle]');
                if (!handle) return;
                const row = handle.closest('[data-idx]');
                if (row) row.setAttribute('draggable', 'true');
            });
            document.addEventListener('mouseup', () => {
                list.querySelectorAll('[draggable="true"]').forEach(el => el.removeAttribute('draggable'));
            });
            list.addEventListener('dragstart', e => {
                const row = e.target.closest('[data-idx]');
                if (!row || row.getAttribute('draggable') !== 'true') {
                    e.preventDefault();
                    return;
                }
                dragFromIdx = +row.dataset.idx;
                row.classList.add('opacity-50');
                if (e.dataTransfer) {
                    e.dataTransfer.effectAllowed = 'move';
                    e.dataTransfer.setData('text/plain', String(dragFromIdx));
                }
            });
            list.addEventListener('dragover', e => {
                if (dragFromIdx === null) return;
                const row = e.target.closest('[data-idx]');
                if (!row) return;
                e.preventDefault();
                if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
                list.querySelectorAll('[data-idx]').forEach(el => el.classList.remove('ring-2', 'ring-blue-500'));
                if (+row.dataset.idx !== dragFromIdx) {
                    row.classList.add('ring-2', 'ring-blue-500');
                }
            });
            list.addEventListener('dragleave', e => {
                const row = e.target.closest('[data-idx]');
                if (row) row.classList.remove('ring-2', 'ring-blue-500');
            });
            list.addEventListener('drop', e => {
                if (dragFromIdx === null) return;
                const row = e.target.closest('[data-idx]');
                if (!row) return;
                e.preventDefault();
                const dropIdx = +row.dataset.idx;
                if (!Number.isNaN(dropIdx) && dropIdx !== dragFromIdx && dragFromIdx >= 0 && dragFromIdx < fields.length) {
                    const [moved] = fields.splice(dragFromIdx, 1);
                    fields.splice(dropIdx, 0, moved);
                    dragFromIdx = null;
                    render();
                    return;
                }
                dragFromIdx = null;
                render();
            });
            list.addEventListener('dragend', () => {
                dragFromIdx = null;
                list.querySelectorAll('[data-idx]').forEach(el => {
                    el.classList.remove('opacity-50', 'ring-2', 'ring-blue-500');
                    el.removeAttribute('draggable');
                });
            });
            list.addEventListener('input', e => {
                const row = e.target.closest('[data-idx]'); if(!row) return;
                const i = +row.dataset.idx, k = e.target.dataset.k;
                if(k === 'label'){
                    const prevAuto = slug(fields[i].label);
                    fields[i].label = e.target.value;
                    if(!fields[i].key || fields[i].key === prevAuto){ fields[i].key = slug(e.target.value); row.querySelector('[data-k="key"]').value = fields[i].key; }
                } else { fields[i][k] = e.target.value; }
                sync();
            });
            list.addEventListener('change', e => {
                const row = e.target.closest('[data-idx]'); if(!row) return;
                const i = +row.dataset.idx, k = e.target.dataset.k;
                fields[i][k] = e.target.type === 'checkbox' ? e.target.checked : e.target.value;
                if(k === 'type' || k === 'hidden' || k === 'width'){ render(); } else { sync(); }
            });
            list.addEventListener('click', e => {
                const btn = e.target.closest('[data-act]');
                if (!btn) return;
                const row = btn.closest('[data-idx]');
                if (!row) return;
                const idx = +row.dataset.idx;
                const act = btn.dataset.act;
                if(act === 'rm' && fields.length > 1){
                    fields.splice(idx, 1); render();
                } else if (act === 'up' && idx > 0) {
                    const [m] = fields.splice(idx, 1);
                    fields.splice(idx - 1, 0, m);
                    render();
                } else if (act === 'down' && idx < fields.length - 1) {
                    const [m] = fields.splice(idx, 1);
                    fields.splice(idx + 1, 0, m);
                    render();
                }
            });
            if(addBtn) addBtn.addEventListener('click', () => {
                fields.push({key:'field_'+(fields.length+1), label:'New Field', type:'text', width:'1/2', required:false, hidden:false, allow_prefill:true, param_name:'', options:'', default_value:''});
                render();
            });
            render();
        })();
        </script>

    {{-- ===================================================================== --}}
    {{-- TAB 2: CONFIRMATIONS (Multiple Rules, Text/Page/Redirect, Query String, Conditional Logic) --}}
    {{-- ===================================================================== --}}
    @elseif($tab === 'confirmations')
        <form method="POST" action="{{ route('admin.forms.settings.confirmations', $form) }}" class="bg-white border border-slate-200 rounded-lg p-6 space-y-5">
            @csrf
            <input type="hidden" name="confirmations_json" id="confirmations-json-input" value="{{ json_encode($form->confirmations()) }}">

            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-4">
                <div>
                    <h2 class="font-display text-base font-semibold text-slate-900">After-Submission Confirmations</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Configure default and conditional confirmation messages, internal page redirects, or external URLs with query string values.</p>
                </div>
                @if($canManage)
                    <button type="button" id="btn-add-confirmation" class="px-3.5 py-2 border border-slate-300 bg-white hover:bg-slate-50 text-xs font-medium rounded-md">+ Add Confirmation Rule</button>
                @endif
            </div>

            <div id="confirmations-editor-list" class="space-y-4"></div>

            @if($canManage)
                <div class="flex justify-end pt-4 border-t border-slate-200">
                    <button type="submit" class="px-5 py-2 hrms-accent-bg text-white text-sm font-medium rounded-md hover:opacity-95">Save Confirmations</button>
                </div>
            @endif
        </form>

        <script>
        (function(){
            const input = document.getElementById('confirmations-json-input');
            const list = document.getElementById('confirmations-editor-list');
            const addBtn = document.getElementById('btn-add-confirmation');
            const fields = @json($form->fields());
            const ops = @json($operators);
            let items = JSON.parse(input.value || '[]');
            const esc = v => String(v ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
            function sync(){ input.value = JSON.stringify(items); }
            function render(){
                list.innerHTML = items.map((c, i) => {
                    c.condition = c.condition || {enabled:false, field:'', operator:'is', value:''};
                    return `
                    <div class="border border-slate-200 rounded-lg p-4 space-y-4 bg-slate-50/40" data-idx="${i}">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2.5">
                            <div class="flex items-center gap-2">
                                <span class="font-semibold text-sm text-slate-900">${esc(c.name || 'Confirmation '+(i+1))}</span>
                                ${c.is_default ? '<span class="px-2 py-0.5 text-[10px] font-semibold bg-emerald-50 border border-emerald-200 text-emerald-700 rounded">Default</span>' : ''}
                            </div>
                            <div class="flex items-center gap-3 text-xs">
                                <label class="inline-flex items-center gap-1"><input type="checkbox" data-k="is_active" ${c.is_active!==false?'checked':''}> Active</label>
                                <label class="inline-flex items-center gap-1"><input type="checkbox" data-k="is_default" ${c.is_default?'checked':''}> Default</label>
                                <button type="button" data-act="dup" class="text-blue-700 hover:underline">Duplicate</button>
                                ${items.length > 1 ? '<button type="button" data-act="rm" class="text-red-700 hover:underline">Delete</button>' : ''}
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <div>
                                <label class="block text-[11px] font-medium text-slate-600 mb-1">Confirmation Name</label>
                                <input type="text" data-k="name" value="${esc(c.name)}" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs">
                            </div>
                            <div>
                                <label class="block text-[11px] font-medium text-slate-600 mb-1">Confirmation Type</label>
                                <select data-k="type" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs">
                                    <option value="text" ${c.type==='text'?'selected':''}>Text Message</option>
                                    <option value="page" ${c.type==='page'?'selected':''}>Internal HRMS / Careers Page</option>
                                    <option value="redirect" ${c.type==='redirect'?'selected':''}>External Redirect URL</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-medium text-slate-600 mb-1">Query String (Pass Field Values)</label>
                                <input type="text" data-k="query_string" value="${esc(c.query_string || '')}" placeholder="ref={entry_code}&email={email}" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs font-mono">
                            </div>
                        </div>
                        ${c.type === 'page' ? `
                        <div>
                            <label class="block text-[11px] font-medium text-slate-600 mb-1">Target Page</label>
                            <select data-k="page_route" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs">
                                <option value="careers.track" ${c.page_route==='careers.track'?'selected':''}>Real-Time Application Tracker</option>
                                <option value="careers.index" ${c.page_route==='careers.index'?'selected':''}>Public Careers Home</option>
                                <option value="admin.workflows.show" ${c.page_route==='admin.workflows.show'?'selected':''}>Workflow Entry Details Page</option>
                            </select>
                        </div>` : ''}
                        ${c.type === 'redirect' ? `
                        <div>
                            <label class="block text-[11px] font-medium text-slate-600 mb-1">Redirect URL</label>
                            <input type="url" data-k="redirect_url" value="${esc(c.redirect_url || '')}" placeholder="https://company.com/thank-you" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs font-mono">
                        </div>` : ''}
                        <div>
                            <label class="block text-[11px] font-medium text-slate-600 mb-1">Confirmation Message (supports Merge Tags)</label>
                            <textarea data-k="message" rows="2" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs">${esc(c.message || '')}</textarea>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-200/70 text-xs">
                            <label class="inline-flex items-center gap-1.5 text-slate-600"><input type="checkbox" data-k="disable_auto_format" ${c.disable_auto_format?'checked':''}> Disable Auto-formatting</label>
                            <div class="flex flex-wrap items-center gap-2">
                                <label class="inline-flex items-center gap-1.5 font-medium text-slate-700"><input type="checkbox" data-ck="enabled" ${c.condition.enabled?'checked':''}> Conditional Logic:</label>
                                <select data-ck="field" class="px-2 py-1 border border-slate-300 bg-white rounded text-xs">
                                    <option value="">Select field...</option>
                                    ${fields.map(f => `<option value="${esc(f.key)}" ${c.condition.field===f.key?'selected':''}>${esc(f.label)}</option>`).join('')}
                                </select>
                                <select data-ck="operator" class="px-2 py-1 border border-slate-300 bg-white rounded text-xs">
                                    ${Object.entries(ops).map(([ok, ov]) => `<option value="${ok}" ${c.condition.operator===ok?'selected':''}>${esc(ov)}</option>`).join('')}
                                </select>
                                <input type="text" data-ck="value" value="${esc(c.condition.value || '')}" placeholder="Value" class="px-2 py-1 border border-slate-300 bg-white rounded text-xs w-32">
                            </div>
                        </div>
                    </div>`;
                }).join('');
                sync();
            }
            list.addEventListener('input', e => {
                const row = e.target.closest('[data-idx]'); if(!row) return;
                const c = items[+row.dataset.idx];
                if(e.target.dataset.k) c[e.target.dataset.k] = e.target.value;
                if(e.target.dataset.ck){ c.condition = c.condition || {}; c.condition[e.target.dataset.ck] = e.target.value; }
                sync();
            });
            list.addEventListener('change', e => {
                const row = e.target.closest('[data-idx]'); if(!row) return;
                const i = +row.dataset.idx, c = items[i];
                if(e.target.dataset.k === 'is_default'){
                    items.forEach((x, idx) => x.is_default = (idx === i));
                    render(); return;
                }
                if(e.target.dataset.k){
                    c[e.target.dataset.k] = e.target.type === 'checkbox' ? e.target.checked : e.target.value;
                    if(e.target.dataset.k === 'type') render(); else sync();
                }
                if(e.target.dataset.ck){
                    c.condition = c.condition || {};
                    c.condition[e.target.dataset.ck] = e.target.type === 'checkbox' ? e.target.checked : e.target.value;
                    sync();
                }
            });
            list.addEventListener('click', e => {
                const row = e.target.closest('[data-idx]'); if(!row) return;
                const i = +row.dataset.idx;
                if(e.target.dataset.act === 'rm'){ items.splice(i, 1); render(); }
                if(e.target.dataset.act === 'dup'){ const cp = JSON.parse(JSON.stringify(items[i])); cp.id=''; cp.name += ' (Copy)'; cp.is_default=false; items.splice(i+1, 0, cp); render(); }
            });
            if(addBtn) addBtn.addEventListener('click', () => {
                items.push({id:'', name:'Conditional Confirmation', is_default:items.length===0, is_active:true, type:'text', message:'Thank you! Entry {entry_code} submitted.', page_route:'', redirect_url:'', query_string:'', disable_auto_format:false, condition:{enabled:false, field:'', operator:'is', value:''}});
                render();
            });
            render();
        })();
        </script>

    {{-- ===================================================================== --}}
    {{-- TAB 3: NOTIFICATIONS (Multiple Rules, Email/Field/Role, CC/BCC/Reply-To, Attachments, Conditional Logic) --}}
    {{-- ===================================================================== --}}
    @elseif($tab === 'notifications')
        <form method="POST" action="{{ route('admin.forms.settings.notifications', $form) }}" class="bg-white border border-slate-200 rounded-lg p-6 space-y-5">
            @csrf
            <input type="hidden" name="notifications_json" id="notifications-json-input" value="{{ json_encode($form->notifications()) }}">

            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-4">
                <div>
                    <h2 class="font-display text-base font-semibold text-slate-900">After-Submission Email Notifications</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Configure admin alerts, submitter receipts, department routing, CC/BCC, file attachments, and conditional email rules.</p>
                </div>
                @if($canManage)
                    <button type="button" id="btn-add-notification" class="px-3.5 py-2 border border-slate-300 bg-white hover:bg-slate-50 text-xs font-medium rounded-md">+ Add Notification Rule</button>
                @endif
            </div>

            <div id="notifications-editor-list" class="space-y-4"></div>

            @if($canManage)
                <div class="flex justify-end pt-4 border-t border-slate-200">
                    <button type="submit" class="px-5 py-2 hrms-accent-bg text-white text-sm font-medium rounded-md hover:opacity-95">Save Notifications</button>
                </div>
            @endif
        </form>

        <script>
        (function(){
            const input = document.getElementById('notifications-json-input');
            const list = document.getElementById('notifications-editor-list');
            const addBtn = document.getElementById('btn-add-notification');
            const fields = @json($form->fields());
            const roles = @json($roles);
            const ops = @json($operators);
            let items = JSON.parse(input.value || '[]');
            const esc = v => String(v ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
            function sync(){ input.value = JSON.stringify(items); }
            function render(){
                if(items.length === 0){
                    list.innerHTML = '<div class="p-6 text-center text-xs text-slate-500 border border-dashed border-slate-300 rounded-md">No notifications configured yet. Click "+ Add Notification Rule" to create an Admin or Submitter email.</div>';
                    sync(); return;
                }
                list.innerHTML = items.map((n, i) => {
                    n.condition = n.condition || {enabled:false, field:'', operator:'is', value:''};
                    return `
                    <div class="border border-slate-200 rounded-lg p-4 space-y-3.5 bg-slate-50/40" data-idx="${i}">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2">
                            <span class="font-semibold text-sm text-slate-900">${esc(n.name || 'Notification '+(i+1))}</span>
                            <div class="flex items-center gap-3 text-xs">
                                <label class="inline-flex items-center gap-1"><input type="checkbox" data-k="is_active" ${n.is_active!==false?'checked':''}> Active</label>
                                <button type="button" data-act="dup" class="text-blue-700 hover:underline">Duplicate</button>
                                <button type="button" data-act="rm" class="text-red-700 hover:underline">Delete</button>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                            <div>
                                <label class="block text-[11px] font-medium text-slate-600 mb-1">Notification Name</label>
                                <input type="text" data-k="name" value="${esc(n.name)}" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs">
                            </div>
                            <div>
                                <label class="block text-[11px] font-medium text-slate-600 mb-1">Trigger Event</label>
                                <select data-k="event" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs">
                                    <option value="form_submitted" ${n.event==='form_submitted'?'selected':''}>Form Submitted</option>
                                    <option value="workflow_completed" ${n.event==='workflow_completed'?'selected':''}>Workflow Completed</option>
                                    <option value="entry_updated" ${n.event==='entry_updated'?'selected':''}>Entry Updated</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-medium text-slate-600 mb-1">Send To</label>
                                <select data-k="send_to_type" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs">
                                    <option value="email" ${n.send_to_type==='email'?'selected':''}>Specify Email Address</option>
                                    <option value="field" ${n.send_to_type==='field'?'selected':''}>Submitted Email Field</option>
                                    <option value="role" ${n.send_to_type==='role'?'selected':''}>Assign to HRMS Role</option>
                                </select>
                            </div>
                            <div>
                                ${n.send_to_type === 'field' ? `
                                    <label class="block text-[11px] font-medium text-slate-600 mb-1">Email Field</label>
                                    <select data-k="send_to_field" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs">
                                        ${fields.map(f => `<option value="${esc(f.key)}" ${n.send_to_field===f.key?'selected':''}>${esc(f.label)} ({${esc(f.key)}})</option>`).join('')}
                                    </select>
                                ` : n.send_to_type === 'role' ? `
                                    <label class="block text-[11px] font-medium text-slate-600 mb-1">Target Role</label>
                                    <select data-k="send_to_role" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs">
                                        ${roles.map(r => `<option value="${esc(r.slug)}" ${n.send_to_role===r.slug?'selected':''}>${esc(r.name)}</option>`).join('')}
                                    </select>
                                ` : `
                                    <label class="block text-[11px] font-medium text-slate-600 mb-1">Recipient Email(s)</label>
                                    <input type="text" data-k="send_to_email" value="${esc(n.send_to_email || '')}" placeholder="hr@company.com, ops@company.com" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs">
                                `}
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-5 gap-3">
                            <div><label class="block text-[11px] text-slate-600 mb-1">From Name</label><input type="text" data-k="from_name" value="${esc(n.from_name || '')}" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs"></div>
                            <div><label class="block text-[11px] text-slate-600 mb-1">From Email</label><input type="text" data-k="from_email" value="${esc(n.from_email || '')}" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs"></div>
                            <div><label class="block text-[11px] text-slate-600 mb-1">Reply-To</label><input type="text" data-k="reply_to" value="${esc(n.reply_to || '')}" placeholder="{email}" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs"></div>
                            <div><label class="block text-[11px] text-slate-600 mb-1">CC</label><input type="text" data-k="cc" value="${esc(n.cc || '')}" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs"></div>
                            <div><label class="block text-[11px] text-slate-600 mb-1">BCC</label><input type="text" data-k="bcc" value="${esc(n.bcc || '')}" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs"></div>
                        </div>
                        <div>
                            <label class="block text-[11px] font-medium text-slate-600 mb-1">Email Subject (supports Merge Tags)</label>
                            <input type="text" data-k="subject" value="${esc(n.subject || '')}" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs">
                        </div>
                        <div>
                            <label class="block text-[11px] font-medium text-slate-600 mb-1">Email Message</label>
                            <textarea data-k="message" rows="3" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs">${esc(n.message || '')}</textarea>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-200/70 text-xs">
                            <div class="flex items-center gap-4 text-slate-600">
                                <label class="inline-flex items-center gap-1.5"><input type="checkbox" data-k="attach_files" ${n.attach_files?'checked':''}> Attach Uploaded Files</label>
                                <label class="inline-flex items-center gap-1.5"><input type="checkbox" data-k="disable_auto_format" ${n.disable_auto_format?'checked':''}> Disable Auto-formatting</label>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <label class="inline-flex items-center gap-1.5 font-medium text-slate-700"><input type="checkbox" data-ck="enabled" ${n.condition.enabled?'checked':''}> Conditional Logic:</label>
                                <select data-ck="field" class="px-2 py-1 border border-slate-300 bg-white rounded text-xs">
                                    <option value="">Select field...</option>
                                    ${fields.map(f => `<option value="${esc(f.key)}" ${n.condition.field===f.key?'selected':''}>${esc(f.label)}</option>`).join('')}
                                </select>
                                <select data-ck="operator" class="px-2 py-1 border border-slate-300 bg-white rounded text-xs">
                                    ${Object.entries(ops).map(([ok, ov]) => `<option value="${ok}" ${n.condition.operator===ok?'selected':''}>${esc(ov)}</option>`).join('')}
                                </select>
                                <input type="text" data-ck="value" value="${esc(n.condition.value || '')}" placeholder="Value" class="px-2 py-1 border border-slate-300 bg-white rounded text-xs w-32">
                            </div>
                        </div>
                    </div>`;
                }).join('');
                sync();
            }
            list.addEventListener('input', e => {
                const row = e.target.closest('[data-idx]'); if(!row) return;
                const n = items[+row.dataset.idx];
                if(e.target.dataset.k) n[e.target.dataset.k] = e.target.value;
                if(e.target.dataset.ck){ n.condition = n.condition || {}; n.condition[e.target.dataset.ck] = e.target.value; }
                sync();
            });
            list.addEventListener('change', e => {
                const row = e.target.closest('[data-idx]'); if(!row) return;
                const n = items[+row.dataset.idx];
                if(e.target.dataset.k){
                    n[e.target.dataset.k] = e.target.type === 'checkbox' ? e.target.checked : e.target.value;
                    if(e.target.dataset.k === 'send_to_type') render(); else sync();
                }
                if(e.target.dataset.ck){
                    n.condition = n.condition || {};
                    n.condition[e.target.dataset.ck] = e.target.type === 'checkbox' ? e.target.checked : e.target.value;
                    sync();
                }
            });
            list.addEventListener('click', e => {
                const row = e.target.closest('[data-idx]'); if(!row) return;
                const i = +row.dataset.idx;
                if(e.target.dataset.act === 'rm'){ items.splice(i, 1); render(); }
                if(e.target.dataset.act === 'dup'){ const cp = JSON.parse(JSON.stringify(items[i])); cp.id=''; cp.name += ' (Copy)'; items.splice(i+1, 0, cp); render(); }
            });
            if(addBtn) addBtn.addEventListener('click', () => {
                items.push({id:'', name:'New Notification', is_active:true, event:'form_submitted', send_to_type:'field', send_to_email:'', send_to_field:'email', send_to_role:'hr-manager', from_name:'', from_email:'', reply_to:'', cc:'', bcc:'', subject:'New Entry: {form_name} ({entry_code})', message:'Hello,\n\nA new entry ({entry_code}) was submitted.', attach_files:false, disable_auto_format:false, condition:{enabled:false, field:'', operator:'is', value:''}});
                render();
            });
            render();
        })();
        </script>

    {{-- ===================================================================== --}}
    {{-- TAB 4: MULTI-STEP WORKFLOW STUDIO (Gravity Flow-Style Steps) --}}
    {{-- ===================================================================== --}}
    @elseif($tab === 'workflow')
        <form method="POST" action="{{ route('admin.forms.settings.workflow', $form) }}" class="bg-white border border-slate-200 rounded-lg p-6 space-y-6">
            @csrf
            <input type="hidden" name="workflow_steps_json" id="workflow-steps-json-input" value="{{ json_encode($wf['steps'] ?? []) }}">

            {{-- General Workflow Settings --}}
            <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end border-b border-slate-200 pb-5">
                <div class="md:col-span-5">
                    <label class="block text-xs font-medium text-slate-700 mb-1">Workflow Name</label>
                    <input type="text" name="workflow_name" value="{{ old('workflow_name', $wf['workflow_name']) }}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
                </div>
                <div class="md:col-span-5">
                    <label class="block text-xs font-medium text-slate-700 mb-1">Internal Workflow Description</label>
                    <input type="text" name="workflow_description" value="{{ old('workflow_description', $wf['description']) }}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">
                </div>
                <div class="md:col-span-2 pb-2">
                    <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-800">
                        <input type="checkbox" name="workflow_is_active" value="1" {{ !empty($wf['is_active']) ? 'checked' : '' }} class="rounded border-slate-300">
                        Workflow Active
                    </label>
                </div>
            </div>

            {{-- Step Navigator --}}
            <div class="rounded-md border border-slate-200 bg-slate-50 p-3.5 space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Step Navigator (Click a step to jump)</span>
                    @if($canManage)
                        <button type="button" id="btn-add-wf-step" class="px-3 py-1.5 hrms-accent-bg text-white text-xs font-medium rounded-md hover:opacity-95">+ Add Workflow Step</button>
                    @endif
                </div>
                <div id="wf-step-navigator" class="flex flex-wrap items-center gap-1.5"></div>
            </div>

            {{-- Step Cards List --}}
            <div id="wf-steps-editor-list" class="space-y-4"></div>

            @if($canManage)
                <div class="flex justify-end pt-4 border-t border-slate-200">
                    <button type="submit" class="px-5 py-2.5 hrms-accent-bg text-white text-sm font-medium rounded-md hover:opacity-95">Save Workflow Configuration</button>
                </div>
            @endif
        </form>

        <script>
        (function(){
            const input = document.getElementById('workflow-steps-json-input');
            const list = document.getElementById('wf-steps-editor-list');
            const nav = document.getElementById('wf-step-navigator');
            const addBtn = document.getElementById('btn-add-wf-step');
            const fields = @json($form->fields());
            const roles = @json($roles);
            const users = @json($users);
            const allForms = @json($allForms);
            const stepTypes = @json($stepTypes);
            const highlights = @json($highlights);
            const ops = @json($operators);
            let steps = JSON.parse(input.value || '[]');
            const esc = v => String(v ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
            const hlBadge = h => ({blue:'border-blue-300 bg-blue-50 text-blue-800',emerald:'border-emerald-300 bg-emerald-50 text-emerald-800',amber:'border-amber-300 bg-amber-50 text-amber-800',rose:'border-rose-300 bg-rose-50 text-rose-800',violet:'border-violet-300 bg-violet-50 text-violet-800',slate:'border-slate-300 bg-slate-100 text-slate-700',none:'border-slate-200 bg-white text-slate-800'}[h] || 'border-slate-200 bg-white text-slate-800');

            function sync(){ input.value = JSON.stringify(steps); }
            function stepOptions(selected){
                return `<option value="next" ${selected==='next'||!selected?'selected':''}>Next Step in Sequence</option>
                        <option value="complete" ${selected==='complete'?'selected':''}>Complete Workflow</option>`
                    + steps.map(s => `<option value="${esc(s.id)}" ${selected===s.id?'selected':''}>Jump to: ${esc(s.name)}</option>`).join('');
            }
            function renderStepSpecific(s){
                if(s.type === 'approval'){
                    return `
                    <div class="border-t border-slate-200 pt-3 space-y-3">
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-amber-700">Approval Step Settings</div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <div>
                                <label class="block text-[11px] text-slate-600 mb-1">Assign to Roles (multi)</label>
                                <div class="flex flex-wrap gap-2 p-2 border border-slate-200 rounded bg-white">
                                    ${roles.map(r => `<label class="inline-flex items-center gap-1 text-[11px]"><input type="checkbox" data-arr="assignee_roles" value="${esc(r.slug)}" ${(s.assignee_roles||[]).includes(r.slug)?'checked':''}> ${esc(r.name)}</label>`).join('')}
                                </div>
                            </div>
                            <div>
                                <label class="block text-[11px] text-slate-600 mb-1">Assign to Specific Users</label>
                                <div class="flex flex-wrap gap-2 p-2 border border-slate-200 rounded bg-white max-h-24 overflow-y-auto">
                                    ${users.map(u => `<label class="inline-flex items-center gap-1 text-[11px]"><input type="checkbox" data-arr="assignee_users" value="${u.id}" ${(s.assignee_users||[]).map(Number).includes(Number(u.id))?'checked':''}> ${esc(u.name)}</label>`).join('')}
                                </div>
                            </div>
                            <div>
                                <label class="block text-[11px] text-slate-600 mb-1">Dynamic Assignee Email Field</label>
                                <select data-k="dynamic_assignee_field" class="w-full px-2 py-1.5 border border-slate-300 bg-white rounded text-xs">
                                    <option value="">None</option>
                                    ${fields.map(f => `<option value="${esc(f.key)}" ${s.dynamic_assignee_field===f.key?'selected':''}>${esc(f.label)}</option>`).join('')}
                                </select>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[11px] text-slate-600 mb-1">Editable Fields During Approval</label>
                                <div class="flex flex-wrap gap-2 p-2 border border-slate-200 rounded bg-white">
                                    ${fields.map(f => `<label class="inline-flex items-center gap-1 text-[11px]"><input type="checkbox" data-arr="editable_fields" value="${esc(f.key)}" ${(s.editable_fields||[]).includes(f.key)?'checked':''}> ${esc(f.label)}</label>`).join('')}
                                </div>
                            </div>
                            <div>
                                <label class="block text-[11px] text-slate-600 mb-1">Approval Instructions</label>
                                <textarea data-k="instructions" rows="2" class="w-full px-2 py-1.5 border border-slate-300 bg-white rounded text-xs">${esc(s.instructions || '')}</textarea>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                            <div><label class="block text-[11px] text-slate-600 mb-1">Approval Routing</label><select data-k="approval_routing" class="w-full px-2 py-1.5 border border-slate-300 bg-white rounded text-xs">${stepOptions(s.approval_routing)}</select></div>
                            <div><label class="block text-[11px] text-slate-600 mb-1">Rejection Routing</label><select data-k="rejection_routing" class="w-full px-2 py-1.5 border border-slate-300 bg-white rounded text-xs">${stepOptions(s.rejection_routing || 'complete')}</select></div>
                            <div><label class="block text-[11px] text-slate-600 mb-1">Approval Confirmation</label><input type="text" data-k="approval_confirmation" value="${esc(s.approval_confirmation || '')}" class="w-full px-2 py-1.5 border border-slate-300 bg-white rounded text-xs"></div>
                            <div><label class="block text-[11px] text-slate-600 mb-1">Rejection Confirmation</label><input type="text" data-k="rejection_confirmation" value="${esc(s.rejection_confirmation || '')}" class="w-full px-2 py-1.5 border border-slate-300 bg-white rounded text-xs"></div>
                        </div>
                        <div class="flex flex-wrap gap-5 text-xs text-slate-600">
                            <label class="inline-flex items-center gap-1.5"><input type="checkbox" data-k="require_comments" ${s.require_comments?'checked':''}> Require Approval/Rejection Comments</label>
                            <label class="inline-flex items-center gap-1.5"><input type="checkbox" data-k="send_email_notification" ${s.send_email_notification?'checked':''}> Email Assigned Approvers</label>
                        </div>
                    </div>`;
                }
                if(s.type === 'user_input'){
                    return `
                    <div class="border-t border-slate-200 pt-3 space-y-3">
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-blue-700">User Input Step Settings</div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <div>
                                <label class="block text-[11px] text-slate-600 mb-1">Assign to Roles</label>
                                <div class="flex flex-wrap gap-2 p-2 border border-slate-200 rounded bg-white">
                                    ${roles.map(r => `<label class="inline-flex items-center gap-1 text-[11px]"><input type="checkbox" data-arr="assignee_roles" value="${esc(r.slug)}" ${(s.assignee_roles||[]).includes(r.slug)?'checked':''}> ${esc(r.name)}</label>`).join('')}
                                </div>
                            </div>
                            <div>
                                <label class="block text-[11px] text-slate-600 mb-1">Editable Fields</label>
                                <div class="flex flex-wrap gap-2 p-2 border border-slate-200 rounded bg-white">
                                    ${fields.map(f => `<label class="inline-flex items-center gap-1 text-[11px]"><input type="checkbox" data-arr="editable_fields" value="${esc(f.key)}" ${(s.editable_fields||[]).includes(f.key)?'checked':''}> ${esc(f.label)}</label>`).join('')}
                                </div>
                            </div>
                            <div>
                                <label class="block text-[11px] text-slate-600 mb-1">Required Fields on Submit</label>
                                <div class="flex flex-wrap gap-2 p-2 border border-slate-200 rounded bg-white">
                                    ${fields.map(f => `<label class="inline-flex items-center gap-1 text-[11px]"><input type="checkbox" data-arr="required_fields" value="${esc(f.key)}" ${(s.required_fields||[]).includes(f.key)?'checked':''}> ${esc(f.label)}</label>`).join('')}
                                </div>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div><label class="block text-[11px] text-slate-600 mb-1">User Instructions</label><input type="text" data-k="instructions" value="${esc(s.instructions || '')}" class="w-full px-2 py-1.5 border border-slate-300 bg-white rounded text-xs"></div>
                            <div><label class="block text-[11px] text-slate-600 mb-1">Confirmation Message</label><input type="text" data-k="confirmation_message" value="${esc(s.confirmation_message || '')}" class="w-full px-2 py-1.5 border border-slate-300 bg-white rounded text-xs"></div>
                        </div>
                        <div class="flex flex-wrap gap-5 text-xs text-slate-600">
                            <label class="inline-flex items-center gap-1.5"><input type="checkbox" data-k="allow_resubmission" ${s.allow_resubmission?'checked':''}> Allow Resubmission</label>
                            <label class="inline-flex items-center gap-1.5"><input type="checkbox" data-k="send_email_notification" ${s.send_email_notification?'checked':''}> Email Assignee Notification</label>
                        </div>
                    </div>`;
                }
                if(s.type === 'notification'){
                    return `
                    <div class="border-t border-slate-200 pt-3 space-y-3">
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-emerald-700">Notification Step Settings</div>
                        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                            <div>
                                <label class="block text-[11px] text-slate-600 mb-1">Recipient Mode</label>
                                <select data-k="send_to_type" class="w-full px-2 py-1.5 border border-slate-300 bg-white rounded text-xs">
                                    <option value="field" ${s.send_to_type==='field'?'selected':''}>Submitted Email Field</option>
                                    <option value="email" ${s.send_to_type==='email'?'selected':''}>Static Email(s)</option>
                                    <option value="role" ${s.send_to_type==='role'?'selected':''}>HRMS Role</option>
                                </select>
                            </div>
                            <div><label class="block text-[11px] text-slate-600 mb-1">Email / Field / Role</label>
                                <input type="text" data-k="${s.send_to_type==='field'?'send_to_field':(s.send_to_type==='role'?'send_to_role':'send_to_email')}" value="${esc(s.send_to_type==='field'?(s.send_to_field||'email'):(s.send_to_type==='role'?(s.send_to_role||'hr-manager'):(s.send_to_email||'')))}" class="w-full px-2 py-1.5 border border-slate-300 bg-white rounded text-xs">
                            </div>
                            <div><label class="block text-[11px] text-slate-600 mb-1">CC / BCC</label><input type="text" data-k="cc" value="${esc(s.cc || '')}" placeholder="cc@company.com" class="w-full px-2 py-1.5 border border-slate-300 bg-white rounded text-xs"></div>
                            <div><label class="block text-[11px] text-slate-600 mb-1">Reply-To</label><input type="text" data-k="reply_to" value="${esc(s.reply_to || '')}" class="w-full px-2 py-1.5 border border-slate-300 bg-white rounded text-xs"></div>
                        </div>
                        <div><label class="block text-[11px] text-slate-600 mb-1">Subject (Merge Tags)</label><input type="text" data-k="subject" value="${esc(s.subject || '')}" class="w-full px-2 py-1.5 border border-slate-300 bg-white rounded text-xs"></div>
                        <div><label class="block text-[11px] text-slate-600 mb-1">Message Body</label><textarea data-k="message" rows="2" class="w-full px-2 py-1.5 border border-slate-300 bg-white rounded text-xs">${esc(s.message || '')}</textarea></div>
                    </div>`;
                }
                if(s.type === 'outgoing_webhook'){
                    return `
                    <div class="border-t border-slate-200 pt-3 space-y-3">
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-violet-700">Outgoing Webhook Step Settings</div>
                        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                            <div class="md:col-span-2"><label class="block text-[11px] text-slate-600 mb-1">Request URL (HTTPS)</label><input type="url" data-k="request_url" value="${esc(s.request_url || '')}" placeholder="https://hooks.example.com/hrms" class="w-full px-2 py-1.5 border border-slate-300 bg-white rounded text-xs font-mono"></div>
                            <div><label class="block text-[11px] text-slate-600 mb-1">HTTP Method</label>
                                <select data-k="http_method" class="w-full px-2 py-1.5 border border-slate-300 bg-white rounded text-xs">
                                    ${['POST','PUT','PATCH','GET'].map(m => `<option value="${m}" ${(s.http_method||'POST')===m?'selected':''}>${m}</option>`).join('')}
                                </select>
                            </div>
                            <div><label class="block text-[11px] text-slate-600 mb-1">Authentication</label>
                                <select data-k="auth_type" class="w-full px-2 py-1.5 border border-slate-300 bg-white rounded text-xs">
                                    <option value="none" ${s.auth_type==='none'?'selected':''}>None</option>
                                    <option value="bearer" ${s.auth_type==='bearer'?'selected':''}>Bearer Token</option>
                                    <option value="api_key" ${s.auth_type==='api_key'?'selected':''}>X-API-Key Header</option>
                                    <option value="basic" ${s.auth_type==='basic'?'selected':''}>Basic Auth (user:pass)</option>
                                </select>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div><label class="block text-[11px] text-slate-600 mb-1">Auth Token / Credentials</label><input type="password" data-k="auth_token" value="${esc(s.auth_token || '')}" placeholder="Secret token or API key" class="w-full px-2 py-1.5 border border-slate-300 bg-white rounded text-xs font-mono"></div>
                            <div><label class="block text-[11px] text-slate-600 mb-1">JSON Field Mapping (key=value per line, supports {merge_tags})</label>
                                <textarea data-map="field_mapping" rows="2" placeholder="name={full_name}&#10;email={email}" class="w-full px-2 py-1.5 border border-slate-300 bg-white rounded text-xs font-mono">${esc((s.field_mapping||[]).map(m => m.key+'='+m.value).join('\n'))}</textarea>
                            </div>
                        </div>
                    </div>`;
                }
                if(s.type === 'incoming_webhook'){
                    const baseOrigin = @json(rtrim(url('/'), '/'));
                    const callbackUrl = baseOrigin + '/api/webhooks/entries/{entry_code}/steps/' + (s.id || 'step_id');
                    return `
                    <div class="border-t border-slate-200 pt-3 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="text-[11px] font-semibold uppercase tracking-wider text-teal-700">Incoming Webhook Step Settings (Pause &amp; Resume via HTTP POST)</div>
                            <span class="text-[10px] font-mono px-2 py-0.5 rounded bg-teal-50 border border-teal-200 text-teal-800">JSON · form-urlencoded · multipart/form-data</span>
                        </div>
                        <div class="bg-teal-50/60 border border-teal-200 rounded p-2.5 text-[11px] text-teal-900 space-y-1">
                            <div class="font-semibold">Unique Step Resume Webhook URL (POST):</div>
                            <div class="font-mono break-all select-all bg-white border border-teal-200 rounded px-2 py-1 text-slate-800">${esc(callbackUrl)}</div>
                            <div class="text-[10px] text-teal-700">REST API v1/v2 aliases also active: <code>/api/webhooks/v1/entries/{entry_code}/steps/${esc(s.id || '')}</code> &amp; <code>/api/webhooks/v2/...</code></div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <div><label class="block text-[11px] text-slate-600 mb-1">Custom Webhook Name</label><input type="text" data-k="webhook_name" value="${esc(s.webhook_name || s.name || '')}" placeholder="e.g., Background Check Callback" class="w-full px-2 py-1.5 border border-slate-300 bg-white rounded text-xs"></div>
                            <div>
                                <label class="block text-[11px] text-slate-600 mb-1">API Key (<code>X-Webhook-Key</code>)</label>
                                <div class="flex gap-1">
                                    <input type="text" data-k="api_key" value="${esc(s.api_key || '')}" placeholder="Auto-generated on save" class="w-full px-2 py-1.5 border border-slate-300 bg-white rounded text-xs font-mono">
                                    <button type="button" data-act="regen-keys" class="px-2 py-1 border border-slate-300 bg-white rounded text-[10px] font-semibold hover:bg-slate-50">Gen</button>
                                </div>
                            </div>
                            <div>
                                <label class="block text-[11px] text-slate-600 mb-1">API Secret (<code>X-Webhook-Secret</code> / HMAC)</label>
                                <input type="text" data-k="api_secret" value="${esc(s.api_secret || '')}" placeholder="Auto-generated on save" class="w-full px-2 py-1.5 border border-slate-300 bg-white rounded text-xs font-mono">
                            </div>
                        </div>
                        <div>
                            <label class="block text-[11px] text-slate-600 mb-1">Incoming Parameter &rarr; Form Field Mapping (one <code>form_field=incoming.nested.param</code> per line; supports arrays &amp; <code>{first} {last}</code> sub-fields)</label>
                            <textarea data-map="field_mapping" rows="3" placeholder="recruiter_notes=verification.summary&#10;proposed_salary=offer.compensation.amount&#10;full_name={candidate.first_name} {candidate.last_name}" class="w-full px-2 py-1.5 border border-slate-300 bg-white rounded text-xs font-mono">${esc((s.field_mapping||[]).map(m => (m.key||m.field||'')+'='+(m.value||m.param||'')).join('\n'))}</textarea>
                        </div>
                        <div class="flex flex-wrap items-center gap-5 text-xs text-slate-700">
                            <label class="inline-flex items-center gap-1.5"><input type="checkbox" data-k="require_https" ${s.require_https?'checked':''}> Require HTTPS / SSL</label>
                            <label class="inline-flex items-center gap-1.5"><input type="checkbox" data-k="validate_rules" ${s.validate_rules?'checked':''}> Enforce Business-Rule Validation (required &amp; dropdown options)</label>
                        </div>
                    </div>`;
                }
                if(s.type === 'form_submission'){
                    return `
                    <div class="border-t border-slate-200 pt-3 space-y-3">
                        <div class="text-[11px] font-semibold uppercase tracking-wider text-indigo-700">Form Submission (Form Connector) Step Settings</div>
                        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                            <div>
                                <label class="block text-[11px] text-slate-600 mb-1">Target Form to Submit</label>
                                <select data-k="target_form_slug" class="w-full px-2 py-1.5 border border-slate-300 bg-white rounded text-xs">
                                    ${allForms.map(af => `<option value="${esc(af.slug)}" ${s.target_form_slug===af.slug?'selected':''}>${esc(af.name)}</option>`).join('')}
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] text-slate-600 mb-1">Assign to Roles</label>
                                <div class="flex flex-wrap gap-2 p-2 border border-slate-200 rounded bg-white">
                                    ${roles.map(r => `<label class="inline-flex items-center gap-1 text-[11px]"><input type="checkbox" data-arr="assignee_roles" value="${esc(r.slug)}" ${(s.assignee_roles||[]).includes(r.slug)?'checked':''}> ${esc(r.name)}</label>`).join('')}
                                </div>
                            </div>
                            <div>
                                <label class="block text-[11px] text-slate-600 mb-1">Submission Instructions</label>
                                <input type="text" data-k="submission_instructions" value="${esc(s.submission_instructions || '')}" class="w-full px-2 py-1.5 border border-slate-300 bg-white rounded text-xs">
                            </div>
                        </div>
                    </div>`;
                }
                if(s.type === 'create_user'){
                    return `<div class="border-t border-slate-200 pt-3 grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div><label class="block text-[11px] text-slate-600 mb-1">Role for Newly Registered HRMS User</label>
                        <select data-k="target_role_slug" class="w-full px-2 py-1.5 border border-slate-300 bg-white rounded text-xs">${roles.map(r => `<option value="${esc(r.slug)}" ${s.target_role_slug===r.slug?'selected':''}>${esc(r.name)}</option>`).join('')}</select></div>
                    </div>`;
                }
                if(s.type === 'update_status'){
                    return `<div class="border-t border-slate-200 pt-3">
                        <label class="block text-[11px] text-slate-600 mb-1">Target Application Stage Key (e.g. screening, offer_extended, hired)</label>
                        <input type="text" data-k="target_status" value="${esc(s.target_status || '')}" class="w-full md:w-72 px-2 py-1.5 border border-slate-300 bg-white rounded text-xs font-mono">
                    </div>`;
                }
                return '';
            }

            function render(){
                nav.innerHTML = steps.length === 0
                    ? '<span class="text-xs text-slate-500">No steps yet — click "+ Add Workflow Step" to build your post-submission workflow.</span>'
                    : steps.map((s, i) => `<a href="#wf-step-card-${i}" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded border text-xs font-medium ${hlBadge(s.highlight)} ${s.is_active===false?'opacity-45 line-through':''}"><span class="font-mono text-[10px]">0${i+1}</span><span>${esc(s.name)}</span></a>${i<steps.length-1?'<span class="text-slate-400 text-xs">&rarr;</span>':''}`).join('');

                list.innerHTML = steps.map((s, i) => {
                    s.condition = s.condition || {enabled:false, field:'', operator:'is', value:''};
                    s.schedule = s.schedule || {enabled:false, mode:'delay', delay_value:0, delay_unit:'hours', run_at:''};
                    s.expiration = s.expiration || {enabled:false, days:7, action:'expire_step'};
                    return `
                    <div id="wf-step-card-${i}" class="border border-slate-200 rounded-lg p-4 bg-slate-50/35 space-y-3.5" data-idx="${i}">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2.5">
                            <div class="flex items-center gap-2">
                                <span class="w-6 h-6 rounded bg-slate-900 text-white font-mono text-xs flex items-center justify-center">0${i+1}</span>
                                <span class="font-semibold text-sm text-slate-900">${esc(s.name)}</span>
                                <span class="px-2 py-0.5 rounded border text-[10px] font-medium ${hlBadge(s.highlight)}">${esc(stepTypes[s.type] || s.type)}</span>
                            </div>
                            <div class="flex flex-wrap items-center gap-2 text-xs">
                                <label class="inline-flex items-center gap-1 mr-1"><input type="checkbox" data-k="is_active" ${s.is_active!==false?'checked':''}> Enabled</label>
                                <button type="button" data-act="up" ${i===0?'disabled':''} class="px-2 py-0.5 border border-slate-200 rounded bg-white disabled:opacity-35">&uarr;</button>
                                <button type="button" data-act="down" ${i===steps.length-1?'disabled':''} class="px-2 py-0.5 border border-slate-200 rounded bg-white disabled:opacity-35">&darr;</button>
                                <button type="button" data-act="dup" class="px-2 py-0.5 border border-blue-200 text-blue-700 rounded bg-white hover:bg-blue-50">Duplicate</button>
                                <button type="button" data-act="rm" class="px-2 py-0.5 border border-red-200 text-red-700 rounded bg-white hover:bg-red-50">Delete</button>
                            </div>
                        </div>

                        {{-- Common Step Settings --}}
                        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                            <div><label class="block text-[11px] font-medium text-slate-600 mb-1">Step Name</label><input type="text" data-k="name" value="${esc(s.name)}" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs"></div>
                            <div><label class="block text-[11px] font-medium text-slate-600 mb-1">Step Type</label>
                                <select data-k="type" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs">
                                    ${Object.entries(stepTypes).map(([tk, tv]) => `<option value="${tk}" ${s.type===tk?'selected':''}>${esc(tv)}</option>`).join('')}
                                </select>
                            </div>
                            <div><label class="block text-[11px] font-medium text-slate-600 mb-1">Visual Highlight</label>
                                <select data-k="highlight" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs">
                                    ${Object.entries(highlights).map(([hk, hv]) => `<option value="${hk}" ${(s.highlight||'none')===hk?'selected':''}>${esc(hv)}</option>`).join('')}
                                </select>
                            </div>
                            <div><label class="block text-[11px] font-medium text-slate-600 mb-1">Next Step</label>
                                <select data-k="next_step" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs">${stepOptions(s.next_step)}</select>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                            <div class="md:col-span-2"><label class="block text-[11px] text-slate-600 mb-1">Internal Step Description</label><input type="text" data-k="description" value="${esc(s.description || '')}" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs"></div>
                            <div><label class="block text-[11px] text-slate-600 mb-1">Due Date (Days after start)</label><input type="number" min="0" data-k="due_days" value="${esc(s.due_days ?? '')}" placeholder="e.g. 3" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs font-mono"></div>
                            <div><label class="block text-[11px] text-slate-600 mb-1">Expiration (Days &amp; Action)</label>
                                <div class="flex items-center gap-1.5">
                                    <input type="checkbox" data-ek="enabled" ${s.expiration.enabled?'checked':''} title="Enable Expiration">
                                    <input type="number" min="1" data-ek="days" value="${esc(s.expiration.days || 7)}" class="w-14 px-1.5 py-1 border border-slate-300 bg-white rounded text-xs font-mono">
                                    <select data-ek="action" class="flex-1 px-1.5 py-1 border border-slate-300 bg-white rounded text-xs">
                                        <option value="expire_step" ${s.expiration.action==='expire_step'?'selected':''}>Expire</option>
                                        <option value="mark_rejected" ${s.expiration.action==='mark_rejected'?'selected':''}>Reject</option>
                                        <option value="route_next" ${s.expiration.action==='route_next'?'selected':''}>Next Step</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        {{-- Condition & Schedule --}}
                        <div class="flex flex-wrap items-center justify-between gap-3 bg-white border border-slate-200 rounded p-2.5 text-xs">
                            <div class="flex flex-wrap items-center gap-2">
                                <label class="inline-flex items-center gap-1.5 font-medium text-slate-700"><input type="checkbox" data-ck="enabled" ${s.condition.enabled?'checked':''}> Step Condition:</label>
                                <select data-ck="field" class="px-2 py-1 border border-slate-300 rounded text-xs">
                                    <option value="">Field...</option>
                                    ${fields.map(f => `<option value="${esc(f.key)}" ${s.condition.field===f.key?'selected':''}>${esc(f.label)}</option>`).join('')}
                                </select>
                                <select data-ck="operator" class="px-2 py-1 border border-slate-300 rounded text-xs">
                                    ${Object.entries(ops).map(([ok, ov]) => `<option value="${ok}" ${s.condition.operator===ok?'selected':''}>${esc(ov)}</option>`).join('')}
                                </select>
                                <input type="text" data-ck="value" value="${esc(s.condition.value || '')}" placeholder="Value" class="px-2 py-1 border border-slate-300 rounded text-xs w-28">
                            </div>
                            <div class="flex items-center gap-2">
                                <label class="inline-flex items-center gap-1 font-medium text-slate-700"><input type="checkbox" data-sk="enabled" ${s.schedule.enabled?'checked':''}> Schedule Delay:</label>
                                <input type="number" min="0" data-sk="delay_value" value="${esc(s.schedule.delay_value || 0)}" class="w-14 px-1.5 py-1 border border-slate-300 rounded text-xs font-mono">
                                <select data-sk="delay_unit" class="px-1.5 py-1 border border-slate-300 rounded text-xs">
                                    <option value="minutes" ${s.schedule.delay_unit==='minutes'?'selected':''}>Minutes</option>
                                    <option value="hours" ${s.schedule.delay_unit==='hours'?'selected':''}>Hours</option>
                                    <option value="days" ${s.schedule.delay_unit==='days'?'selected':''}>Days</option>
                                </select>
                            </div>
                        </div>

                        ${renderStepSpecific(s)}
                    </div>`;
                }).join('');
                sync();
            }

            list.addEventListener('input', e => {
                const row = e.target.closest('[data-idx]'); if(!row) return;
                const s = steps[+row.dataset.idx];
                if(e.target.dataset.k) s[e.target.dataset.k] = e.target.value;
                if(e.target.dataset.ck){ s.condition = s.condition || {}; s.condition[e.target.dataset.ck] = e.target.value; }
                if(e.target.dataset.sk){ s.schedule = s.schedule || {}; s.schedule[e.target.dataset.sk] = e.target.value; }
                if(e.target.dataset.ek){ s.expiration = s.expiration || {}; s.expiration[e.target.dataset.ek] = e.target.value; }
                if(e.target.dataset.map){
                    s[e.target.dataset.map] = e.target.value.split('\n').map(l => l.trim()).filter(Boolean).map(l => {
                        const [k, ...rest] = l.split('=');
                        return {key:(k||'').trim(), value:rest.join('=').trim()};
                    });
                }
                sync();
            });
            list.addEventListener('change', e => {
                const row = e.target.closest('[data-idx]'); if(!row) return;
                const s = steps[+row.dataset.idx];
                if(e.target.dataset.arr){
                    const arrKey = e.target.dataset.arr;
                    s[arrKey] = Array.isArray(s[arrKey]) ? s[arrKey] : [];
                    const val = e.target.value;
                    if(e.target.checked){ if(!s[arrKey].includes(val)) s[arrKey].push(val); }
                    else { s[arrKey] = s[arrKey].filter(x => String(x) !== String(val)); }
                    sync(); return;
                }
                if(e.target.dataset.k){
                    s[e.target.dataset.k] = e.target.type === 'checkbox' ? e.target.checked : e.target.value;
                    if(['type','highlight','is_active','send_to_type'].includes(e.target.dataset.k)) render(); else sync();
                }
                if(e.target.dataset.ck){ s.condition = s.condition || {}; s.condition[e.target.dataset.ck] = e.target.type==='checkbox'?e.target.checked:e.target.value; sync(); }
                if(e.target.dataset.sk){ s.schedule = s.schedule || {}; s.schedule[e.target.dataset.sk] = e.target.type==='checkbox'?e.target.checked:e.target.value; sync(); }
                if(e.target.dataset.ek){ s.expiration = s.expiration || {}; s.expiration[e.target.dataset.ek] = e.target.type==='checkbox'?e.target.checked:e.target.value; sync(); }
            });
            list.addEventListener('click', e => {
                const row = e.target.closest('[data-idx]'); if(!row) return;
                const i = +row.dataset.idx, act = e.target.dataset.act;
                if(!act) return;
                if(act==='up' && i>0){ [steps[i-1], steps[i]] = [steps[i], steps[i-1]]; render(); }
                if(act==='down' && i<steps.length-1){ [steps[i+1], steps[i]] = [steps[i], steps[i+1]]; render(); }
                if(act==='rm'){ steps.splice(i, 1); render(); }
                if(act==='dup'){ const cp = JSON.parse(JSON.stringify(steps[i])); cp.id='step_'+Date.now(); cp.name += ' (Copy)'; steps.splice(i+1, 0, cp); render(); }
                if(act==='regen-keys'){
                    const randHex = len => Array.from(crypto.getRandomValues(new Uint8Array(len))).map(b=>b.toString(16).padStart(2,'0')).join('');
                    steps[i].api_key = 'whk_' + randHex(12);
                    steps[i].api_secret = 'whs_' + randHex(18);
                    render();
                }
            });
            if(addBtn) addBtn.addEventListener('click', () => {
                steps.push({
                    id: 'step_' + (steps.length + 1) + '_' + Math.floor(Math.random()*999),
                    name: 'New Approval Step',
                    description: '',
                    type: 'approval',
                    highlight: 'blue',
                    is_active: true,
                    due_days: 3,
                    next_step: 'next',
                    assignee_roles: ['hr-manager'],
                    assignee_users: [],
                    editable_fields: [],
                    required_fields: [],
                    approval_routing: 'next',
                    rejection_routing: 'complete',
                    condition: {enabled:false, field:'', operator:'is', value:''},
                    schedule: {enabled:false, mode:'delay', delay_value:0, delay_unit:'hours', run_at:''},
                    expiration: {enabled:false, days:7, action:'expire_step'}
                });
                render();
            });
            render();
        })();
        </script>

    {{-- ===================================================================== --}}
    {{-- TAB 5: INCOMING WEBHOOKS (CREATE NEW FORM ENTRIES FROM EXTERNAL APPS) --}}
    {{-- ===================================================================== --}}
    @else
        <form method="POST" action="{{ route('admin.forms.settings.webhooks', $form) }}" class="bg-white border border-slate-200 rounded-lg p-6 space-y-5">
            @csrf
            <input type="hidden" name="incoming_webhooks_json" id="incoming-webhooks-json-input" value="{{ json_encode($incomingWebhooks) }}">

            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-4">
                <div>
                    <h2 class="font-display text-base font-semibold text-slate-900">Incoming Webhooks — Create Form Entries &amp; Start Workflows</h2>
                    <p class="text-xs text-slate-500 mt-0.5">Configure multiple external system webhooks to POST JSON, form-urlencoded, or multipart/form-data payloads, create entries, return the new Entry ID, and launch this form's workflow.</p>
                </div>
                @if($canManage)
                    <button type="button" id="btn-add-incoming-webhook" class="px-3.5 py-2 hrms-accent-bg text-white text-xs font-medium rounded-md hover:opacity-95">+ Add Incoming Webhook</button>
                @endif
            </div>

            <div id="incoming-webhooks-editor-list" class="space-y-4"></div>

            @if($canManage)
                <div class="flex justify-end pt-4 border-t border-slate-200">
                    <button type="submit" class="px-5 py-2 hrms-accent-bg text-white text-sm font-medium rounded-md hover:opacity-95">Save Incoming Webhooks</button>
                </div>
            @endif
        </form>

        <script>
        (function(){
            const input = document.getElementById('incoming-webhooks-json-input');
            const list = document.getElementById('incoming-webhooks-editor-list');
            const addBtn = document.getElementById('btn-add-incoming-webhook');
            const baseOrigin = @json(rtrim(url('/'), '/'));
            const formSlug = @json($form->slug);
            let hooks = JSON.parse(input.value || '[]');
            const esc = v => String(v ?? '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
            const randHex = len => Array.from(crypto.getRandomValues(new Uint8Array(len))).map(b=>b.toString(16).padStart(2,'0')).join('');
            function sync(){ input.value = JSON.stringify(hooks); }
            function webhookUrl(h){
                const prefix = h.api_version === 'v1' ? '/api/webhooks/v1/forms/' : (h.api_version === 'v2' ? '/api/webhooks/v2/forms/' : '/api/webhooks/forms/');
                return baseOrigin + prefix + formSlug + '/' + (h.id || 'webhook');
            }
            function render(){
                if(hooks.length === 0){
                    list.innerHTML = '<div class="p-6 text-center text-xs text-slate-500 border border-dashed border-slate-300 rounded-md">No incoming entry webhooks configured yet. Click "+ Add Incoming Webhook" to connect an external app (ATS, ERP, Zapier, Make, Slack, or custom API).</div>';
                    sync(); return;
                }
                list.innerHTML = hooks.map((h, i) => `
                    <div class="border border-slate-200 rounded-lg p-4 space-y-3.5 bg-slate-50/40" data-idx="${i}">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2.5">
                            <div class="flex items-center gap-2">
                                <span class="px-2 py-0.5 rounded bg-teal-600 text-white text-[10px] font-bold">POST</span>
                                <span class="font-semibold text-sm text-slate-900">${esc(h.name || 'Webhook '+(i+1))}</span>
                            </div>
                            <div class="flex items-center gap-3 text-xs">
                                <label class="inline-flex items-center gap-1"><input type="checkbox" data-k="is_active" ${h.is_active!==false?'checked':''}> Active</label>
                                <button type="button" data-act="regen" class="text-teal-700 hover:underline">Regenerate Keys</button>
                                <button type="button" data-act="rm" class="text-red-700 hover:underline">Delete</button>
                            </div>
                        </div>
                        <div class="bg-white border border-teal-200 rounded p-2.5 text-[11px] space-y-1">
                            <div class="font-semibold text-teal-900">Unique Endpoint URL (returns HTTP 201 with <code>entry_id</code> &amp; <code>entry_code</code>):</div>
                            <div class="font-mono break-all select-all text-slate-800">${esc(webhookUrl(h))}</div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                            <div><label class="block text-[11px] text-slate-600 mb-1">Webhook Name</label><input type="text" data-k="name" value="${esc(h.name || '')}" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs"></div>
                            <div>
                                <label class="block text-[11px] text-slate-600 mb-1">API Route Version</label>
                                <select data-k="api_version" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs">
                                    <option value="rest" ${(h.api_version||'rest')==='rest'?'selected':''}>REST API (/api/webhooks/...)</option>
                                    <option value="v1" ${h.api_version==='v1'?'selected':''}>Web API v1 (/api/webhooks/v1/...)</option>
                                    <option value="v2" ${h.api_version==='v2'?'selected':''}>Web API v2 (/api/webhooks/v2/...)</option>
                                </select>
                            </div>
                            <div><label class="block text-[11px] text-slate-600 mb-1">API Key (<code>X-Webhook-Key</code>)</label><input type="text" data-k="api_key" value="${esc(h.api_key || '')}" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs font-mono"></div>
                            <div><label class="block text-[11px] text-slate-600 mb-1">API Secret (<code>X-Webhook-Secret</code>)</label><input type="text" data-k="api_secret" value="${esc(h.api_secret || '')}" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs font-mono"></div>
                        </div>
                        <div>
                            <label class="block text-[11px] text-slate-600 mb-1">Field Mapping (<code>form_field=incoming.nested.path</code> per line — leave blank for automatic direct key matching)</label>
                            <textarea data-map="field_mapping" rows="3" placeholder="full_name={candidate.first} {candidate.last}&#10;email=candidate.contact.email&#10;department=job.department" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs font-mono">${esc((h.field_mapping||[]).map(m => (m.key||m.field||'')+'='+(m.value||m.param||'')).join('\n'))}</textarea>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-200/70 text-xs text-slate-700">
                            <div class="flex flex-wrap gap-4">
                                <label class="inline-flex items-center gap-1.5"><input type="checkbox" data-k="require_https" ${h.require_https?'checked':''}> Require HTTPS / SSL</label>
                                <label class="inline-flex items-center gap-1.5"><input type="checkbox" data-k="validate_rules" ${h.validate_rules?'checked':''}> Enforce Business-Rule Validation (required &amp; valid options)</label>
                            </div>
                            <span class="text-[11px] text-slate-500">Formats: JSON, form-urlencoded, multipart/form-data</span>
                        </div>
                    </div>
                `).join('');
                sync();
            }
            list.addEventListener('input', e => {
                const row = e.target.closest('[data-idx]'); if(!row) return;
                const h = hooks[+row.dataset.idx];
                if(e.target.dataset.k) h[e.target.dataset.k] = e.target.value;
                if(e.target.dataset.map){
                    h.field_mapping = e.target.value.split('\n').map(l => l.trim()).filter(Boolean).map(l => {
                        const [k, ...rest] = l.split('=');
                        return {key:(k||'').trim(), value:rest.join('=').trim()};
                    });
                }
                sync();
            });
            list.addEventListener('change', e => {
                const row = e.target.closest('[data-idx]'); if(!row) return;
                const h = hooks[+row.dataset.idx];
                if(e.target.dataset.k){
                    h[e.target.dataset.k] = e.target.type === 'checkbox' ? e.target.checked : e.target.value;
                    if(e.target.dataset.k === 'api_version') render(); else sync();
                }
            });
            list.addEventListener('click', e => {
                const row = e.target.closest('[data-idx]'); if(!row) return;
                const i = +row.dataset.idx;
                if(e.target.dataset.act === 'rm'){ hooks.splice(i, 1); render(); }
                if(e.target.dataset.act === 'regen'){ hooks[i].api_key = 'whk_'+randHex(12); hooks[i].api_secret = 'whs_'+randHex(18); render(); }
            });
            if(addBtn) addBtn.addEventListener('click', () => {
                hooks.push({
                    id: 'wh_' + randHex(5),
                    name: 'External System Webhook ' + (hooks.length + 1),
                    is_active: true,
                    api_version: 'rest',
                    api_key: 'whk_' + randHex(12),
                    api_secret: 'whs_' + randHex(18),
                    require_https: true,
                    validate_rules: true,
                    field_mapping: []
                });
                render();
            });
            render();
        })();
        </script>
    @endif
</div>
@endsection
