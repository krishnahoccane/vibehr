@php
    $builderId = $builderId ?? 'workflow-builder';
    $inputName = $inputName ?? 'workflow_stages_json';
    $initialStages = $initialStages ?? [];
    $resetStages = $resetStages ?? $initialStages;
    $resetLabel = $resetLabel ?? 'Reset to System Default';
@endphp

<div id="{{ $builderId }}" class="space-y-4">
    <input type="hidden" name="{{ $inputName }}" id="{{ $builderId }}-input" value="{{ json_encode($initialStages) }}">

    {{-- Live Visual Pipeline Preview --}}
    <div class="rounded-md border border-slate-200 bg-slate-50/80 p-3.5 space-y-2.5">
        <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-semibold text-slate-700">Live Pipeline Preview</span>
            <span class="text-[11px] text-slate-500" data-role="stage-summary"></span>
        </div>
        <div class="flex flex-wrap items-center gap-1.5" data-role="pipeline-preview"></div>
        <div class="flex flex-wrap items-center gap-1.5 pt-1 border-t border-slate-200/70" data-role="exit-preview"></div>
    </div>

    {{-- Editable Stage List --}}
    <div class="space-y-2.5" data-role="stage-list"></div>

    <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
        <button type="button" data-action="add-stage" class="px-3.5 py-2 border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 text-xs font-medium rounded-md">
            + Add Workflow Stage
        </button>
        <button type="button" data-action="reset-stages" class="text-xs text-slate-500 hover:text-slate-900 underline underline-offset-2">
            {{ $resetLabel }}
        </button>
    </div>
</div>

<script>
(function () {
    const root = document.getElementById(@json($builderId));
    if (!root) return;

    const hiddenInput = document.getElementById(@json($builderId . '-input'));
    const listEl = root.querySelector('[data-role="stage-list"]');
    const pipelinePreviewEl = root.querySelector('[data-role="pipeline-preview"]');
    const exitPreviewEl = root.querySelector('[data-role="exit-preview"]');
    const summaryEl = root.querySelector('[data-role="stage-summary"]');
    const addBtn = root.querySelector('[data-action="add-stage"]');
    const resetBtn = root.querySelector('[data-action="reset-stages"]');

    const resetTemplate = @json($resetStages);
    let stages = [];
    try {
        stages = JSON.parse(hiddenInput.value || '[]');
        if (!Array.isArray(stages)) stages = [];
    } catch (_e) {
        stages = [];
    }

    function slugifyKey(text, fallbackIndex) {
        const slug = String(text || '')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '_')
            .replace(/^_+|_+$/g, '')
            .slice(0, 48);
        return slug || ('stage_' + (fallbackIndex + 1));
    }

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function syncInput() {
        const payload = stages.map(function (st, idx) {
            const type = ['pipeline', 'hired', 'exit'].includes(st.type) ? st.type : 'pipeline';
            return {
                key: st.key && st.key.trim() ? st.key.trim() : slugifyKey(st.label, idx),
                label: String(st.label || '').trim(),
                description: String(st.description || '').trim(),
                type: type,
                is_terminal: type === 'hired' || type === 'exit',
                is_negative: type === 'exit',
                requires_interview: !!st.requires_interview,
                requires_offer_approval: !!st.requires_offer_approval
            };
        });
        hiddenInput.value = JSON.stringify(payload);
    }

    function renderPreview() {
        const pipeline = stages.filter(function (s) { return s.type !== 'exit' && (s.label || '').trim() !== ''; });
        const exits = stages.filter(function (s) { return s.type === 'exit' && (s.label || '').trim() !== ''; });

        if (summaryEl) {
            summaryEl.textContent = pipeline.length + ' pipeline stages · ' + exits.length + ' exit outcomes';
        }

        if (pipelinePreviewEl) {
            pipelinePreviewEl.innerHTML = pipeline.map(function (st, idx) {
                const isFinal = st.type === 'hired';
                const cls = isFinal
                    ? 'border-emerald-300 bg-emerald-50 text-emerald-900'
                    : 'border-slate-300 bg-white text-slate-800';
                const arrow = idx < pipeline.length - 1
                    ? '<span class="text-slate-400 text-xs px-0.5">&rarr;</span>'
                    : '';
                return '<span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded border text-xs font-medium ' + cls + '">'
                    + '<span class="font-mono text-[10px] opacity-60">0' + (idx + 1) + '</span>'
                    + '<span>' + escapeHtml(st.label) + '</span></span>' + arrow;
            }).join('');
        }

        if (exitPreviewEl) {
            if (exits.length === 0) {
                exitPreviewEl.innerHTML = '<span class="text-[11px] text-slate-400">No exit outcomes configured (add Rejected or Withdrawn if needed).</span>';
            } else {
                exitPreviewEl.innerHTML = '<span class="text-[11px] text-slate-500 mr-1">Exit outcomes:</span>' + exits.map(function (st) {
                    return '<span class="inline-flex items-center px-2 py-0.5 rounded border border-red-200 bg-red-50 text-red-700 text-[11px] font-medium">'
                        + escapeHtml(st.label) + '</span>';
                }).join('');
            }
        }
    }

    function renderList() {
        listEl.innerHTML = stages.map(function (st, idx) {
            const type = ['pipeline', 'hired', 'exit'].includes(st.type) ? st.type : 'pipeline';
            return '<div class="border border-slate-200 rounded-md p-3.5 bg-white space-y-3" data-stage-row="' + idx + '">'
                + '<div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-start">'
                +   '<div class="md:col-span-5">'
                +     '<label class="block text-[11px] font-medium text-slate-600 mb-1">Stage Name</label>'
                +     '<input type="text" data-field="label" value="' + escapeHtml(st.label) + '" placeholder="e.g. Portfolio Review" class="w-full px-2.5 py-1.5 border border-slate-300 rounded text-sm">'
                +   '</div>'
                +   '<div class="md:col-span-4">'
                +     '<label class="block text-[11px] font-medium text-slate-600 mb-1">Stage Type</label>'
                +     '<select data-field="type" class="w-full px-2.5 py-1.5 border border-slate-300 rounded text-sm bg-white">'
                +       '<option value="pipeline"' + (type === 'pipeline' ? ' selected' : '') + '>Pipeline Stage (Active Step)</option>'
                +       '<option value="hired"' + (type === 'hired' ? ' selected' : '') + '>Final Hired / Success Stage</option>'
                +       '<option value="exit"' + (type === 'exit' ? ' selected' : '') + '>Exit / Closed (Rejected, Withdrawn)</option>'
                +     '</select>'
                +   '</div>'
                +   '<div class="md:col-span-3 flex items-center justify-end gap-1.5 pt-5">'
                +     '<button type="button" data-row-action="up" ' + (idx === 0 ? 'disabled' : '') + ' title="Move Up" class="px-2 py-1 border border-slate-200 rounded text-xs text-slate-600 hover:bg-slate-50 disabled:opacity-35">&uarr;</button>'
                +     '<button type="button" data-row-action="down" ' + (idx === stages.length - 1 ? 'disabled' : '') + ' title="Move Down" class="px-2 py-1 border border-slate-200 rounded text-xs text-slate-600 hover:bg-slate-50 disabled:opacity-35">&darr;</button>'
                +     '<button type="button" data-row-action="remove" ' + (stages.length <= 2 ? 'disabled' : '') + ' class="px-2 py-1 border border-red-200 text-red-700 rounded text-xs hover:bg-red-50 disabled:opacity-35">Remove</button>'
                +   '</div>'
                + '</div>'
                + '<div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-center">'
                +   '<div class="md:col-span-7">'
                +     '<input type="text" data-field="description" value="' + escapeHtml(st.description) + '" placeholder="Candidate-facing stage description (optional)" class="w-full px-2.5 py-1.5 border border-slate-200 rounded text-xs text-slate-700">'
                +   '</div>'
                +   '<div class="md:col-span-5 flex flex-wrap items-center gap-4 text-xs text-slate-600">'
                +     '<label class="inline-flex items-center gap-1.5 cursor-pointer"><input type="checkbox" data-field="requires_interview"' + (st.requires_interview ? ' checked' : '') + ' class="rounded border-slate-300"> Interview details</label>'
                +     '<label class="inline-flex items-center gap-1.5 cursor-pointer"><input type="checkbox" data-field="requires_offer_approval"' + (st.requires_offer_approval ? ' checked' : '') + ' class="rounded border-slate-300"> Offer permission</label>'
                +   '</div>'
                + '</div>'
                + '</div>';
        }).join('');

        syncInput();
        renderPreview();
    }

    listEl.addEventListener('input', function (e) {
        const row = e.target.closest('[data-stage-row]');
        if (!row) return;
        const idx = parseInt(row.getAttribute('data-stage-row'), 10);
        const field = e.target.getAttribute('data-field');
        if (!field || !stages[idx]) return;

        if (field === 'label') {
            const oldAutoKey = slugifyKey(stages[idx].label, idx);
            stages[idx].label = e.target.value;
            if (!stages[idx].key || stages[idx].key === oldAutoKey || stages[idx].isNew) {
                stages[idx].key = slugifyKey(e.target.value, idx);
            }
        } else if (field === 'description') {
            stages[idx].description = e.target.value;
        }
        syncInput();
        renderPreview();
    });

    listEl.addEventListener('change', function (e) {
        const row = e.target.closest('[data-stage-row]');
        if (!row) return;
        const idx = parseInt(row.getAttribute('data-stage-row'), 10);
        const field = e.target.getAttribute('data-field');
        if (!field || !stages[idx]) return;

        if (field === 'type') {
            stages[idx].type = e.target.value;
            stages[idx].is_terminal = e.target.value === 'hired' || e.target.value === 'exit';
            stages[idx].is_negative = e.target.value === 'exit';
        } else if (field === 'requires_interview') {
            stages[idx].requires_interview = e.target.checked;
        } else if (field === 'requires_offer_approval') {
            stages[idx].requires_offer_approval = e.target.checked;
        }
        syncInput();
        renderPreview();
    });

    listEl.addEventListener('click', function (e) {
        const btn = e.target.closest('[data-row-action]');
        if (!btn) return;
        const row = btn.closest('[data-stage-row]');
        if (!row) return;
        const idx = parseInt(row.getAttribute('data-stage-row'), 10);
        const action = btn.getAttribute('data-row-action');

        if (action === 'up' && idx > 0) {
            const tmp = stages[idx - 1];
            stages[idx - 1] = stages[idx];
            stages[idx] = tmp;
            renderList();
        } else if (action === 'down' && idx < stages.length - 1) {
            const tmp = stages[idx + 1];
            stages[idx + 1] = stages[idx];
            stages[idx] = tmp;
            renderList();
        } else if (action === 'remove' && stages.length > 2) {
            stages.splice(idx, 1);
            renderList();
        }
    });

    if (addBtn) {
        addBtn.addEventListener('click', function () {
            const insertAt = stages.findIndex(function (s) { return s.type === 'hired' || s.type === 'exit'; });
            const newStage = {
                key: 'custom_stage_' + (stages.length + 1),
                label: 'New Stage',
                description: '',
                type: 'pipeline',
                is_terminal: false,
                is_negative: false,
                requires_interview: false,
                requires_offer_approval: false,
                isNew: true
            };
            if (insertAt > 0) {
                stages.splice(insertAt, 0, newStage);
            } else {
                stages.push(newStage);
            }
            renderList();
            const rows = listEl.querySelectorAll('[data-stage-row]');
            const focusIdx = insertAt > 0 ? insertAt : stages.length - 1;
            const labelInput = rows[focusIdx]?.querySelector('[data-field="label"]');
            if (labelInput) {
                labelInput.focus();
                labelInput.select();
            }
        });
    }

    if (resetBtn) {
        resetBtn.addEventListener('click', function () {
            stages = JSON.parse(JSON.stringify(resetTemplate));
            renderList();
        });
    }

    const parentForm = root.closest('form');
    if (parentForm) {
        parentForm.addEventListener('submit', function () {
            syncInput();
        });
    }

    renderList();
})();
</script>
