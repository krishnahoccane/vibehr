import './index.css';
import { LARAVEL_FILES, downloadLaravelProjectBundle } from './laravelFiles.ts';
import {
  ALL_PERMISSIONS,
  LOGIN_STYLES,
  MENU_STYLES,
  SYSTEM_DEFAULT_WORKFLOW,
  UI_THEMES,
  cloneWorkflowStages,
  createInitialData,
  findWorkflowStage,
  getActiveRole,
  getAllDistinctStageOptions,
  getAllowedTransitions,
  getExitStages,
  getInitialStage,
  getPipelineStages,
  getStageStepIndex,
  getStageTone,
  hasPermission,
  loadAppData,
  normalizeWorkflowStages,
  resolveJobApplicationForm,
  resolveJobWorkflow,
  saveAppData,
  type AppData,
  type ApplicationRecord,
  type ApplicationStatusKey,
  type JobRecord,
  type LoginStyleKey,
  type MenuStyleKey,
  type RoleRecord,
  type ThemeKey,
  type ThemePreset,
  type WorkflowStage,
  type WorkflowStageType,
} from './state.ts';
import {
  createDefaultStep,
  createSampleAttachmentDataUrl,
  generateWebhookToken,
  getFieldColSpanClass,
  getSafeAllowedExtensions,
  resolveFormQueryPrefill,
  type AutomationStepType,
  type ConditionOperator,
  type FormAttachmentMeta,
  type FormConfirmationRule,
  type FormFieldDef,
  type FormNotificationRule,
  type HrmsFormRecord,
  type IncomingWebhookConfig,
  type StepHighlight,
} from './formsWorkflowData.ts';
import {
  executePreviewFormSubmission,
  parseIncomingRawPayload,
  processPreviewApproval,
  processPreviewUserInput,
  renderFormSettingsView,
  renderFormSubmitView,
  renderFormsIndexView,
  renderWorkflowDashboardView,
  renderWorkflowDetailView,
  resolvePreviewEntryAttachments,
  restartPreviewWorkflow,
  resumePreviewIncomingWebhookStep,
  triggerPreviewIncomingWebhookCreate,
  type FormConfirmationResult,
  type FormSettingsTab,
  type PreviewAttachmentItem,
  type WorkflowDashTab,
} from './formsWorkflowUi.ts';

type WorkspaceView =
  | 'dashboard'
  | 'jobs'
  | 'job_form'
  | 'applications'
  | 'application_detail'
  | 'forms'
  | 'form_settings'
  | 'form_submit'
  | 'workflows_dashboard'
  | 'workflow_detail'
  | 'roles'
  | 'role_form'
  | 'settings'
  | 'installer'
  | 'login_preview'
  | 'careers'
  | 'careers_apply'
  | 'careers_track'
  | 'laravel_code';

interface UiState {
  view: WorkspaceView;
  settingsTab: 'appearance' | 'workflow' | 'firebase' | 'smtp' | 'redis';
  isLoggedIn: boolean;
  installerStep: 1 | 2 | 3 | 4 | 5 | 6;
  editingJobId: number | null;
  editingRoleId: number | null;
  selectedApplicationId: number | null;
  selectedJobIdForApply: number | null;
  trackingCode: string;
  jobSearch: string;
  jobStatusFilter: 'all' | 'active' | 'inactive';
  appSearch: string;
  appJobFilter: string;
  appStatusFilter: string;
  selectedSourcePath: string;
  sourceSearch: string;
  toast: { type: 'success' | 'error' | 'info'; message: string } | null;
  // OTP transient state for candidate application form
  otpCountryCode: string;
  otpMobile: string;
  otpSentCode: string | null;
  otpVerified: boolean;
  otpMessage: string;
  verifiedMobiles: string[];
  // SMTP test verification gates
  settingsSmtpTested: boolean;
  installSmtpTested: boolean;
  // Workflow builder drafts
  settingsWorkflowDraft: WorkflowStage[];
  jobUseDefaultWorkflow: boolean;
  jobWorkflowDraft: WorkflowStage[];
  // Forms & Workflow Automation Suite UI state
  showCreateFormModal: boolean;
  selectedFormId: number | null;
  formSettingsTab: FormSettingsTab;
  workflowDashTab: WorkflowDashTab;
  selectedWorkflowEntryId: number | null;
  parentEntryIdForForm: number | null;
  lastFormConfirmation: FormConfirmationResult | null;
  wfStatusFormFilter: string;
  wfStatusStateFilter: string;
  wfShowSubmitter: boolean;
  wfShowLastUpdated: boolean;
  previewQueryString: string;
  previewAttachmentModal: {
    title: string;
    name: string;
    sizeLabel: string;
    mimeType: string;
    dataUrl: string;
  } | null;
}

const COUNTRY_ISD_CODES: Array<{ code: string; iso: string; name: string }> = [
  { code: '+91', iso: 'IN', name: 'India' },
  { code: '+1', iso: 'US', name: 'United States' },
  { code: '+44', iso: 'GB', name: 'United Kingdom' },
  { code: '+971', iso: 'AE', name: 'United Arab Emirates' },
  { code: '+1', iso: 'CA', name: 'Canada' },
  { code: '+61', iso: 'AU', name: 'Australia' },
  { code: '+65', iso: 'SG', name: 'Singapore' },
  { code: '+49', iso: 'DE', name: 'Germany' },
  { code: '+33', iso: 'FR', name: 'France' },
  { code: '+966', iso: 'SA', name: 'Saudi Arabia' },
  { code: '+974', iso: 'QA', name: 'Qatar' },
  { code: '+965', iso: 'KW', name: 'Kuwait' },
  { code: '+968', iso: 'OM', name: 'Oman' },
  { code: '+973', iso: 'BH', name: 'Bahrain' },
  { code: '+60', iso: 'MY', name: 'Malaysia' },
  { code: '+63', iso: 'PH', name: 'Philippines' },
  { code: '+62', iso: 'ID', name: 'Indonesia' },
  { code: '+66', iso: 'TH', name: 'Thailand' },
  { code: '+84', iso: 'VN', name: 'Vietnam' },
  { code: '+81', iso: 'JP', name: 'Japan' },
  { code: '+82', iso: 'KR', name: 'South Korea' },
  { code: '+86', iso: 'CN', name: 'China' },
  { code: '+852', iso: 'HK', name: 'Hong Kong' },
  { code: '+31', iso: 'NL', name: 'Netherlands' },
  { code: '+353', iso: 'IE', name: 'Ireland' },
  { code: '+41', iso: 'CH', name: 'Switzerland' },
  { code: '+46', iso: 'SE', name: 'Sweden' },
  { code: '+34', iso: 'ES', name: 'Spain' },
  { code: '+39', iso: 'IT', name: 'Italy' },
  { code: '+48', iso: 'PL', name: 'Poland' },
  { code: '+351', iso: 'PT', name: 'Portugal' },
  { code: '+64', iso: 'NZ', name: 'New Zealand' },
  { code: '+55', iso: 'BR', name: 'Brazil' },
  { code: '+52', iso: 'MX', name: 'Mexico' },
  { code: '+27', iso: 'ZA', name: 'South Africa' },
  { code: '+234', iso: 'NG', name: 'Nigeria' },
  { code: '+254', iso: 'KE', name: 'Kenya' },
  { code: '+20', iso: 'EG', name: 'Egypt' },
  { code: '+90', iso: 'TR', name: 'Turkey' },
  { code: '+972', iso: 'IL', name: 'Israel' },
  { code: '+92', iso: 'PK', name: 'Pakistan' },
  { code: '+880', iso: 'BD', name: 'Bangladesh' },
  { code: '+94', iso: 'LK', name: 'Sri Lanka' },
  { code: '+977', iso: 'NP', name: 'Nepal' },
];

let appData: AppData = loadAppData();

const ui: UiState = {
  view: 'dashboard',
  settingsTab: 'appearance',
  isLoggedIn: true,
  installerStep: 1,
  editingJobId: null,
  editingRoleId: null,
  selectedApplicationId: null,
  selectedJobIdForApply: null,
  trackingCode: appData.applications[0]?.trackingCode ?? '',
  jobSearch: '',
  jobStatusFilter: 'all',
  appSearch: '',
  appJobFilter: '',
  appStatusFilter: '',
  selectedSourcePath: LARAVEL_FILES[0]?.path ?? 'routes/web.php',
  sourceSearch: '',
  toast: null,
  otpCountryCode: '+91',
  otpMobile: '',
  otpSentCode: null,
  otpVerified: false,
  otpMessage: '',
  verifiedMobiles: [],
  settingsSmtpTested: false,
  installSmtpTested: false,
  settingsWorkflowDraft: cloneWorkflowStages(appData.settings.defaultWorkflow),
  jobUseDefaultWorkflow: true,
  jobWorkflowDraft: cloneWorkflowStages(appData.settings.defaultWorkflow),
  showCreateFormModal: false,
  selectedFormId: appData.forms[0]?.id ?? null,
  formSettingsTab: 'workflow',
  workflowDashTab: 'inbox',
  selectedWorkflowEntryId: appData.formEntries[0]?.id ?? null,
  parentEntryIdForForm: null,
  lastFormConfirmation: null,
  wfStatusFormFilter: '',
  wfStatusStateFilter: '',
  wfShowSubmitter: true,
  wfShowLastUpdated: true,
  previewQueryString: '',
  previewAttachmentModal: null,
};

const SAFE_PREVIEW_DATA_URL_PREFIXES = [
  'data:image/png;',
  'data:image/jpeg;',
  'data:image/jpg;',
  'data:image/webp;',
  'data:image/gif;',
  'data:image/svg+xml;',
  'data:application/pdf;',
  'data:text/plain;',
];

function isSafePreviewDataUrl(url: string): boolean {
  const lower = String(url ?? '').toLowerCase();
  return SAFE_PREVIEW_DATA_URL_PREFIXES.some((p) => lower.startsWith(p));
}

function readFileAsDataUrl(file: File): Promise<string> {
  return new Promise((resolve) => {
    const reader = new FileReader();
    reader.onload = () => resolve(typeof reader.result === 'string' ? reader.result : '');
    reader.onerror = () => resolve('');
    reader.readAsDataURL(file);
  });
}

async function readUploadedFileMeta(file: File, fieldLabel: string): Promise<FormAttachmentMeta> {
  const bytes = file.size || 0;
  const sizeLabel =
    bytes >= 1048576 ? `${(bytes / 1048576).toFixed(2)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
  const lowerName = (file.name || '').toLowerCase();
  let mimeType = file.type || '';
  if (!mimeType) {
    if (lowerName.endsWith('.pdf')) mimeType = 'application/pdf';
    else if (lowerName.endsWith('.png')) mimeType = 'image/png';
    else if (lowerName.endsWith('.jpg') || lowerName.endsWith('.jpeg')) mimeType = 'image/jpeg';
    else if (lowerName.endsWith('.webp')) mimeType = 'image/webp';
    else if (lowerName.endsWith('.txt')) mimeType = 'text/plain';
  }

  let dataUrl = '';
  if (bytes > 0 && bytes <= 1.5 * 1024 * 1024) {
    const rawUrl = await readFileAsDataUrl(file);
    if (isSafePreviewDataUrl(rawUrl)) {
      dataUrl = rawUrl;
    }
  }
  if (!dataUrl) {
    dataUrl = createSampleAttachmentDataUrl(fieldLabel || 'Uploaded Document', `${file.name} (${sizeLabel})`);
  }

  return {
    name: file.name,
    sizeLabel,
    mimeType: dataUrl.startsWith('data:image/svg+xml') ? 'image/svg+xml' : mimeType || 'image/svg+xml',
    dataUrl,
  };
}

function triggerAttachmentDownload(meta: FormAttachmentMeta): void {
  if (!isSafePreviewDataUrl(meta.dataUrl)) {
    showToast('Unable to download unsupported attachment format.', 'error');
    return;
  }
  const a = document.createElement('a');
  a.href = meta.dataUrl;
  a.download = meta.name || 'attachment';
  document.body.appendChild(a);
  a.click();
  a.remove();
}

function resolveApplicationAttachmentItems(app: ApplicationRecord): PreviewAttachmentItem[] {
  const linkedEntry =
    appData.formEntries.find((e) => e.data?.tracking_code === app.trackingCode) ??
    appData.formEntries.find(
      (e) =>
        e.submitterEmail.toLowerCase() === app.email.toLowerCase() &&
        appData.forms.find((f) => f.id === e.formId)?.slug === 'job-application'
    );
  const linkedForm = linkedEntry ? appData.forms.find((f) => f.id === linkedEntry.formId) : undefined;
  const items = linkedEntry ? resolvePreviewEntryAttachments(linkedForm, linkedEntry) : [];
  const byKey = new Map<string, PreviewAttachmentItem>(items.map((it) => [it.key, it]));

  Object.entries(app.attachments ?? {}).forEach(([k, meta]) => {
    const existing = byKey.get(k);
    if (!existing || !existing.hasFile) {
      byKey.set(k, {
        key: k,
        label: existing?.label || (k === 'resume' ? 'Resume / CV' : k.replace(/_/g, ' ')),
        required: existing?.required ?? k === 'resume',
        hasFile: true,
        filename: meta.name,
        sizeLabel: meta.sizeLabel,
        mimeType: meta.mimeType,
        meta,
      });
    }
  });

  if (!byKey.has('resume') && app.resumeName) {
    byKey.set('resume', {
      key: 'resume',
      label: 'Resume / CV',
      required: true,
      hasFile: true,
      filename: app.resumeName,
      sizeLabel: '',
      mimeType: 'image/svg+xml',
      meta: null,
    });
  }

  return Array.from(byKey.values());
}

function renderWorkflowPipelineBadges(stages: WorkflowStage[]): string {
  const pipeline = getPipelineStages(stages);
  const exits = getExitStages(stages);

  const pipelineHtml =
    pipeline.length === 0
      ? '<span class="text-xs text-red-600">Add at least 2 pipeline stages (including a final hired stage).</span>'
      : pipeline
          .map((st, idx) => {
            const label = st.label.trim() || `Stage ${idx + 1}`;
            const pillClass =
              st.type === 'hired'
                ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
                : 'bg-white border-slate-200 text-slate-800';
            return `
              <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded border text-xs font-medium ${pillClass}">
                <span class="font-mono text-[10px] opacity-65">${String(idx + 1).padStart(2, '0')}</span>
                <span>${esc(label)}</span>
              </span>
              ${idx < pipeline.length - 1 ? '<span class="text-slate-400 text-xs">&rarr;</span>' : ''}
            `;
          })
          .join('');

  const exitsHtml =
    exits.length > 0
      ? `<span class="text-slate-300 mx-1">|</span>
         <span class="text-[11px] text-slate-500">Exit:</span>
         ${exits
           .map(
             (st) =>
               `<span class="inline-flex items-center px-2 py-0.5 rounded border border-red-200 bg-red-50 text-red-700 text-[11px] font-medium">${esc(st.label.trim() || 'Exit')}</span>`
           )
           .join('')}`
      : '';

  return pipelineHtml + exitsHtml;
}

function renderPreviewWorkflowBuilder(
  target: 'default' | 'job',
  stages: WorkflowStage[],
  canEdit: boolean,
  resetLabel: string
): string {
  return `
    <div class="space-y-4" data-wf-builder="${target}">
      <div class="rounded-md border border-slate-200 bg-slate-50 p-3.5">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
          <span class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Live Workflow Pipeline Preview</span>
          <span class="text-[11px] text-slate-500">Candidates progress left-to-right; Exit stages are terminal outcomes</span>
        </div>
        <div id="wf-preview-bar-${target}" class="flex flex-wrap items-center gap-1.5">
          ${renderWorkflowPipelineBadges(stages)}
        </div>
      </div>

      <div class="space-y-2.5">
        ${stages
          .map(
            (st, idx) => `
          <div class="border border-slate-200 rounded-md p-3.5 bg-white space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div class="flex items-center gap-2">
                <span class="inline-flex items-center justify-center w-6 h-6 rounded bg-slate-100 text-slate-700 font-mono text-xs font-semibold">${String(idx + 1).padStart(2, '0')}</span>
                <span class="text-xs font-semibold text-slate-900" data-wf-heading="${target}-${idx}">${esc(st.label || `Stage ${idx + 1}`)}</span>
                <span class="text-[11px] font-mono text-slate-400">(${esc(st.key)})</span>
              </div>
              ${
                canEdit
                  ? `<div class="flex items-center gap-1.5">
                      <button type="button" data-wf-target="${target}" data-wf-action="up" data-wf-index="${idx}" ${idx === 0 ? 'disabled' : ''} class="px-2 py-1 text-[11px] border border-slate-200 rounded text-slate-600 hover:bg-slate-50 disabled:opacity-35">Up</button>
                      <button type="button" data-wf-target="${target}" data-wf-action="down" data-wf-index="${idx}" ${idx === stages.length - 1 ? 'disabled' : ''} class="px-2 py-1 text-[11px] border border-slate-200 rounded text-slate-600 hover:bg-slate-50 disabled:opacity-35">Down</button>
                      <button type="button" data-wf-target="${target}" data-wf-action="remove" data-wf-index="${idx}" ${stages.length <= 2 ? 'disabled' : ''} class="px-2 py-1 text-[11px] border border-red-200 rounded text-red-700 hover:bg-red-50 disabled:opacity-35">Remove</button>
                    </div>`
                  : ''
              }
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
              <div>
                <label class="block text-[11px] font-medium text-slate-600 mb-1">Stage Name <span class="text-red-500">*</span></label>
                <input type="text" value="${esc(st.label)}" ${!canEdit ? 'readonly' : ''} data-wf-target="${target}" data-wf-index="${idx}" data-wf-field="label" placeholder="e.g. Manager Interview" class="w-full px-2.5 py-1.5 border border-slate-300 rounded text-xs" />
              </div>
              <div>
                <label class="block text-[11px] font-medium text-slate-600 mb-1">Stage Type</label>
                <select ${!canEdit ? 'disabled' : ''} data-wf-target="${target}" data-wf-index="${idx}" data-wf-field="type" class="w-full px-2.5 py-1.5 border border-slate-300 bg-white rounded text-xs">
                  <option value="pipeline" ${st.type === 'pipeline' ? 'selected' : ''}>Active Pipeline Step</option>
                  <option value="hired" ${st.type === 'hired' ? 'selected' : ''}>Final Hired / Success</option>
                  <option value="exit" ${st.type === 'exit' ? 'selected' : ''}>Terminal Exit (Rejected / Withdrawn)</option>
                </select>
              </div>
              <div>
                <label class="block text-[11px] font-medium text-slate-600 mb-1">Candidate Description</label>
                <input type="text" value="${esc(st.description)}" ${!canEdit ? 'readonly' : ''} data-wf-target="${target}" data-wf-index="${idx}" data-wf-field="description" placeholder="Shown on live tracker..." class="w-full px-2.5 py-1.5 border border-slate-300 rounded text-xs" />
              </div>
            </div>

            <div class="flex flex-wrap items-center gap-5 pt-1">
              <label class="inline-flex items-center gap-1.5 text-xs text-slate-600">
                <input type="checkbox" ${st.requiresInterview ? 'checked' : ''} ${!canEdit ? 'disabled' : ''} data-wf-target="${target}" data-wf-index="${idx}" data-wf-field="requiresInterview" class="rounded border-slate-300" />
                Interview stage (highlights scheduling)
              </label>
              <label class="inline-flex items-center gap-1.5 text-xs text-slate-600">
                <input type="checkbox" ${st.requiresOfferApproval ? 'checked' : ''} ${!canEdit ? 'disabled' : ''} data-wf-target="${target}" data-wf-index="${idx}" data-wf-field="requiresOfferApproval" class="rounded border-slate-300" />
                Requires offer-approval permission
              </label>
            </div>
          </div>
        `
          )
          .join('')}
      </div>

      ${
        canEdit
          ? `<div class="flex flex-wrap items-center justify-between gap-3 pt-1">
              <button type="button" data-wf-target="${target}" data-wf-action="add" class="px-3 py-1.5 border border-slate-300 bg-white hover:bg-slate-50 text-slate-800 text-xs font-medium rounded-md">
                + Add Workflow Stage
              </button>
              <button type="button" data-wf-target="${target}" data-wf-action="reset" class="text-xs text-slate-500 hover:text-slate-900 hover:underline">
                ${esc(resetLabel)}
              </button>
            </div>`
          : ''
      }
    </div>
  `;
}

function getWorkflowDraft(target: 'default' | 'job'): WorkflowStage[] {
  return target === 'default' ? ui.settingsWorkflowDraft : ui.jobWorkflowDraft;
}

function syncWorkflowPreviewBar(target: 'default' | 'job'): void {
  const bar = document.getElementById(`wf-preview-bar-${target}`);
  if (bar) {
    bar.innerHTML = renderWorkflowPipelineBadges(getWorkflowDraft(target));
  }
}

function buildPreviewFullPhone(countryCode: string, localInput: string): string {
  const code = countryCode.replace(/[^\d+]/g, '');
  const digits = localInput.replace(/\D+/g, '');
  if (!code || !digits) return '';
  return `${code.startsWith('+') ? code : `+${code}`}${digits}`;
}

function isPreviewMobileVerified(fullPhone: string): boolean {
  if (!/^\+\d{7,16}$/.test(fullPhone)) return false;
  if (ui.verifiedMobiles.includes(fullPhone)) return true;
  return appData.applications.some((a) => a.mobileNumber === fullPhone && a.mobileVerified);
}

function syncApplyMobileVerificationDom(): void {
  const countrySelect = document.getElementById('apply-country-code') as HTMLSelectElement | null;
  const localInput = document.getElementById('apply-mobile-input') as HTMLInputElement | null;
  const hiddenMobile = document.getElementById('apply-full-mobile') as HTMLInputElement | null;
  const sendBtn = document.getElementById('preview-send-otp-btn') as HTMLButtonElement | null;
  const verifiedBadge = document.getElementById('preview-mobile-verified-badge');
  const otpRow = document.getElementById('preview-otp-verify-row');
  const statusEl = document.getElementById('preview-otp-status');
  const msgEl = document.getElementById('preview-otp-message');
  const submitBtn = document.getElementById('preview-apply-submit-btn') as HTMLButtonElement | null;

  if (!countrySelect || !localInput) return;

  const formEl = document.getElementById('candidate-apply-form');
  const otpRequired = formEl
    ? formEl.getAttribute('data-otp-required') === '1'
    : appData.settings.firebase.otpEnabled;
  ui.otpCountryCode = countrySelect.value;
  ui.otpMobile = localInput.value;
  const fullPhone = buildPreviewFullPhone(ui.otpCountryCode, ui.otpMobile);
  if (hiddenMobile) hiddenMobile.value = fullPhone;

  const alreadyVerified = isPreviewMobileVerified(fullPhone);
  ui.otpVerified = alreadyVerified;

  if (alreadyVerified) {
    ui.otpSentCode = null;
    sendBtn?.classList.add('hidden');
    verifiedBadge?.classList.remove('hidden');
    otpRow?.classList.add('hidden');
    if (statusEl) {
      statusEl.textContent = 'Verified';
      statusEl.className = 'text-xs font-medium text-emerald-700';
    }
    if (msgEl) {
      msgEl.textContent = 'This mobile number is already verified. You can submit your application directly.';
    }
    if (submitBtn) submitBtn.disabled = false;
  } else {
    verifiedBadge?.classList.add('hidden');
    if (otpRequired) {
      sendBtn?.classList.remove('hidden');
    }
    if (!ui.otpSentCode) {
      otpRow?.classList.add('hidden');
    }
    if (statusEl) {
      statusEl.textContent = otpRequired ? 'Verification Required' : 'OTP Optional';
      statusEl.className = otpRequired
        ? 'text-xs font-medium text-amber-700'
        : 'text-xs font-medium text-slate-500';
    }
    if (msgEl && !ui.otpSentCode) {
      msgEl.textContent = '';
    }
    if (submitBtn) submitBtn.disabled = otpRequired;
  }
}

let toastTimer: number | null = null;

function esc(value: string | number | null | undefined): string {
  return String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

function showToast(message: string, type: 'success' | 'error' | 'info' = 'success'): void {
  ui.toast = { type, message };
  if (toastTimer !== null) {
    window.clearTimeout(toastTimer);
  }
  toastTimer = window.setTimeout(() => {
    ui.toast = null;
    render();
  }, 4200);
  render();
}

function formatNow(): string {
  const now = new Date();
  return now.toLocaleDateString('en-US', { month: 'short', day: '2-digit', year: 'numeric' }) +
    ' ' +
    now.toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit', hour12: false });
}

function getJobById(id: number): JobRecord | undefined {
  return appData.jobs.find((j) => j.id === id);
}

function getApplicantCount(jobId: number): number {
  return appData.applications.filter((a) => a.jobId === jobId).length;
}

function toneTextClass(tone: 'neutral' | 'info' | 'warning' | 'success' | 'danger'): string {
  switch (tone) {
    case 'success':
      return 'text-emerald-700';
    case 'warning':
      return 'text-amber-700';
    case 'danger':
      return 'text-red-700';
    case 'info':
      return 'text-blue-700';
    default:
      return 'text-slate-600';
  }
}

function employmentLabel(type: JobRecord['employmentType']): string {
  const map: Record<JobRecord['employmentType'], string> = {
    full_time: 'Full Time',
    part_time: 'Part Time',
    contract: 'Contract',
    internship: 'Internship',
  };
  return map[type];
}

function workModeLabel(mode: JobRecord['workMode']): string {
  const map: Record<JobRecord['workMode'], string> = {
    onsite: 'On-site',
    hybrid: 'Hybrid',
    remote: 'Remote',
  };
  return map[mode];
}

function getActiveTheme(): ThemePreset {
  return UI_THEMES[appData.settings.uiTheme] ?? UI_THEMES['slate-cobalt'];
}

function isSuperAdmin(): boolean {
  return appData.activeRoleSlug === 'super-admin';
}

function getCompanyName(): string {
  return appData.settings.companyName.trim() || 'Company HRMS';
}

function getBreadcrumb(): string {
  const brand = getCompanyName();
  const settingsTabLabel: Record<UiState['settingsTab'], string> = {
    appearance: 'Appearance',
    workflow: 'Application Workflow',
    firebase: 'Firebase OTP',
    smtp: 'SMTP Mail',
    redis: 'Redis',
  };
  const map: Record<WorkspaceView, string> = {
    dashboard: `${brand} / Dashboard`,
    jobs: `${brand} / Jobs`,
    job_form: ui.editingJobId ? `${brand} / Jobs / Edit Opening` : `${brand} / Jobs / Create Opening`,
    applications: `${brand} / Applications`,
    application_detail: `${brand} / Applications / Candidate Workflow`,
    forms: `${brand} / Forms & Post-Submission Automation`,
    form_settings: `${brand} / Forms / ${ui.formSettingsTab.charAt(0).toUpperCase() + ui.formSettingsTab.slice(1)} Settings`,
    form_submit: `${brand} / Forms / Live Submission`,
    workflows_dashboard: `${brand} / Workflow Dashboard / ${ui.workflowDashTab.charAt(0).toUpperCase() + ui.workflowDashTab.slice(1)}`,
    workflow_detail: `${brand} / Workflow Dashboard / Entry Details`,
    roles: `${brand} / Roles & Permissions`,
    role_form: ui.editingRoleId ? `${brand} / Roles / Edit Role` : `${brand} / Roles / Create Role`,
    settings: `${brand} / Settings / ${settingsTabLabel[ui.settingsTab]}`,
    installer: `Setup Wizard / Step ${ui.installerStep} of 6`,
    login_preview: `${brand} / Login Page Preview (${LOGIN_STYLES[appData.settings.loginStyle].name})`,
    careers: `${brand} / Careers`,
    careers_apply: `${brand} / Careers / Candidate Application`,
    careers_track: `${brand} / Careers / Status Tracker`,
    laravel_code: `Laravel 12/13 & MySQL Source / ${ui.selectedSourcePath}`,
  };
  return map[ui.view];
}

function renderHeaderActions(): string {
  const theme = getActiveTheme();
  if (ui.view === 'dashboard' || ui.view === 'jobs') {
    if (!hasPermission(appData, 'jobs.create')) return '';
    return `<button type="button" data-action="new-job" class="px-4 py-2 ${theme.accentBg} text-white text-xs font-medium rounded-md transition-colors whitespace-nowrap shrink-0">Create Job</button>`;
  }
  if (ui.view === 'roles') {
    if (!hasPermission(appData, 'roles.create')) return '';
    return `<button type="button" data-action="new-role" class="px-4 py-2 ${theme.accentBg} text-white text-xs font-medium rounded-md transition-colors whitespace-nowrap shrink-0">Create Role</button>`;
  }
  if (ui.view === 'careers' || ui.view === 'careers_apply') {
    return `<button type="button" data-nav="careers_track" class="px-4 py-2 border border-slate-300 bg-white text-slate-800 text-xs font-medium rounded-md hover:bg-slate-50 transition-colors whitespace-nowrap shrink-0">Track Application</button>`;
  }
  if (ui.view === 'installer') {
    return `<button type="button" data-nav="login_preview" class="px-4 py-2 border border-slate-300 bg-white text-slate-800 text-xs font-medium rounded-md hover:bg-slate-50 transition-colors whitespace-nowrap shrink-0">Preview Login Page</button>`;
  }
  if (ui.view === 'laravel_code') {
    return `<button type="button" data-action="download-laravel" class="px-4 py-2 ${theme.accentBg} text-white text-xs font-medium rounded-md transition-colors whitespace-nowrap shrink-0">Download Laravel Bundle (.sh)</button>`;
  }
  return '';
}

function renderNavigationShell(): string {
  const activeRole = getActiveRole(appData);
  const theme = getActiveTheme();
  const menuStyle = appData.settings.menuStyle;
  const isHorizontal = menuStyle === 'top-horizontal';
  const isDark = menuStyle === 'sidebar-dark';
  const isCompact = menuStyle === 'sidebar-compact';
  const brandTitle = getCompanyName();
  const initials = brandTitle
    .split(/\s+/)
    .slice(0, 2)
    .map((w) => w[0] ?? '')
    .join('')
    .toUpperCase();

  const isNavActive = (view: WorkspaceView): boolean =>
    ui.view === view ||
    (view === 'jobs' && ui.view === 'job_form') ||
    (view === 'applications' && ui.view === 'application_detail') ||
    (view === 'forms' && (ui.view === 'form_settings' || ui.view === 'form_submit')) ||
    (view === 'workflows_dashboard' && ui.view === 'workflow_detail') ||
    (view === 'roles' && ui.view === 'role_form') ||
    (view === 'careers' && ui.view === 'careers_apply');

  if (isHorizontal) {
    const topLink = (view: WorkspaceView, label: string, perm?: string): string => {
      if (perm && !hasPermission(appData, perm)) return '';
      const active = isNavActive(view);
      return `<button type="button" data-nav="${view}" class="text-xs font-medium whitespace-nowrap shrink-0 transition-colors ${
        active ? 'text-white underline underline-offset-8' : 'text-white/75 hover:text-white'
      }">${esc(label)}</button>`;
    };

    return `
      <header class="${theme.panelDark} text-white border-b border-white/10 shrink-0">
        <div class="max-w-7xl mx-auto px-6 h-16 flex items-center justify-between gap-6">
          <button type="button" data-nav="dashboard" class="font-display text-base font-bold tracking-tight whitespace-nowrap shrink-0">
            ${esc(brandTitle)}
          </button>
          <nav class="flex items-center gap-5 overflow-x-auto py-1">
            ${topLink('dashboard', 'Dashboard', 'dashboard.view')}
            ${topLink('jobs', 'Jobs', 'jobs.view')}
            ${topLink('applications', 'Applications', 'applications.view')}
            ${topLink('forms', 'Forms & Rules', 'forms.view')}
            ${topLink('workflows_dashboard', 'Workflows', 'workflows.inbox')}
            ${topLink('roles', 'Roles', 'roles.view')}
            ${topLink('settings', 'Settings', 'settings.view')}
            ${topLink('careers', 'Careers')}
            ${topLink('login_preview', 'Login Style')}
            ${topLink('installer', '6-Step Setup')}
            ${topLink('laravel_code', 'Laravel Code')}
          </nav>
          <select id="active-role-switcher" aria-label="Active RBAC role" class="px-2.5 py-1.5 bg-white/10 border border-white/20 rounded-md text-xs text-white shrink-0">
            ${appData.roles
              .map(
                (r) =>
                  `<option value="${esc(r.slug)}" class="text-slate-900" ${r.slug === appData.activeRoleSlug ? 'selected' : ''}>${esc(r.name)}</option>`
              )
              .join('')}
          </select>
        </div>
      </header>
    `;
  }

  const navBtn = (view: WorkspaceView, label: string, compactLabel: string, perm?: string): string => {
    const allowed = !perm || hasPermission(appData, perm);
    const active = isNavActive(view);

    if (!allowed) {
      return `<div class="px-3 py-2 text-xs ${isDark ? 'text-white/30' : 'text-slate-400'} cursor-not-allowed flex items-center ${isCompact ? 'justify-center' : 'justify-between'}" title="Restricted for role: ${esc(activeRole.name)}">
        <span>${esc(isCompact ? compactLabel : label)}</span>
        ${isCompact ? '' : '<span class="text-[11px]">Locked</span>'}
      </div>`;
    }

    const activeCls = isDark ? 'bg-white/15 text-white' : `${theme.accentBg} text-white`;
    const idleCls = isDark
      ? 'text-white/75 hover:bg-white/10 hover:text-white'
      : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900';

    return `<button type="button" data-nav="${view}" title="${esc(label)}" class="w-full ${isCompact ? 'text-center px-1.5 py-2 text-[11px]' : 'text-left px-3 py-2 text-sm'} rounded-md font-medium transition-colors whitespace-nowrap truncate ${
      active ? activeCls : idleCls
    }">${esc(isCompact ? compactLabel : label)}</button>`;
  };

  return `
    <aside class="${isCompact ? 'w-24' : 'w-64'} ${isDark ? `${theme.panelDark} text-white border-r border-white/10` : 'bg-white text-slate-900 border-r border-slate-200'} flex flex-col shrink-0 min-h-screen">
      <div class="h-16 ${isCompact ? 'px-2 justify-center' : 'px-6'} flex items-center border-b ${isDark ? 'border-white/10' : 'border-slate-200'}">
        <button type="button" data-nav="dashboard" class="font-display ${isCompact ? 'text-base' : 'text-lg'} font-bold tracking-tight whitespace-nowrap truncate">
          ${esc(isCompact ? initials : brandTitle)}
        </button>
      </div>

      <div class="flex-1 ${isCompact ? 'px-2' : 'px-3'} py-5 space-y-5 overflow-y-auto">
        <div>
          ${isCompact ? '' : `<div class="px-3 mb-2 text-xs font-medium ${isDark ? 'text-white/45' : 'text-slate-400'}">HR Administration</div>`}
          <nav class="space-y-1">
            ${navBtn('dashboard', 'Dashboard', 'Home', 'dashboard.view')}
            ${navBtn('jobs', 'Jobs', 'Jobs', 'jobs.view')}
            ${navBtn('applications', 'Applications', 'Apps', 'applications.view')}
            ${navBtn('forms', 'Forms & Rules', 'Forms', 'forms.view')}
            ${navBtn('workflows_dashboard', 'Workflow Dashboard', 'Inbox', 'workflows.inbox')}
            ${navBtn('roles', 'Roles & Permissions', 'RBAC', 'roles.view')}
            ${navBtn('settings', 'Settings', 'Config', 'settings.view')}
          </nav>
        </div>

        <div>
          ${isCompact ? '' : `<div class="px-3 mb-2 text-xs font-medium ${isDark ? 'text-white/45' : 'text-slate-400'}">Candidate &amp; Auth</div>`}
          <nav class="space-y-1">
            ${navBtn('careers', 'Public Careers Portal', 'Careers')}
            ${navBtn('careers_track', 'Real-Time Tracker', 'Track')}
            ${navBtn('login_preview', 'Login Page Preview', 'Login')}
          </nav>
        </div>

        <div>
          ${isCompact ? '' : `<div class="px-3 mb-2 text-xs font-medium ${isDark ? 'text-white/45' : 'text-slate-400'}">Setup &amp; Codebase</div>`}
          <nav class="space-y-1">
            ${navBtn('installer', '6-Step Setup Wizard', 'Install')}
            ${navBtn('laravel_code', `Laravel + MySQL (${LARAVEL_FILES.length})`, 'Code')}
          </nav>
        </div>
      </div>

      <div class="${isCompact ? 'p-2' : 'p-4'} border-t ${isDark ? 'border-white/10 bg-black/15' : 'border-slate-200 bg-slate-50/60'} space-y-2">
        ${isCompact ? '' : `<div class="text-xs ${isDark ? 'text-white/60' : 'text-slate-500'}">Preview as RBAC Role</div>`}
        <select id="active-role-switcher" aria-label="Active RBAC role" class="w-full px-2 py-1.5 ${isDark ? 'bg-white/10 border-white/20 text-white' : 'bg-white border-slate-300 text-slate-800'} border rounded-md text-xs font-medium">
          ${appData.roles
            .map(
              (r) =>
                `<option value="${esc(r.slug)}" class="text-slate-900" ${r.slug === appData.activeRoleSlug ? 'selected' : ''}>${esc(isCompact ? r.name.split(' ')[0] : `${r.name} (${r.permissions.length})`)}</option>`
            )
            .join('')}
        </select>
        ${
          isCompact
            ? ''
            : `<div class="text-xs ${isDark ? 'text-white/75' : 'text-slate-600'} pt-1 flex items-center justify-between gap-2">
                <div class="min-w-0">
                  <div class="font-medium ${isDark ? 'text-white' : 'text-slate-900'} truncate">${esc(appData.settings.superAdmin.name)}</div>
                  <div class="opacity-75 truncate">${ui.isLoggedIn ? 'Signed In' : 'Logged Out'}</div>
                </div>
                <button type="button" data-action="toggle-auth" class="px-2 py-1 text-[11px] rounded border ${
                  isDark ? 'border-white/20 text-white hover:bg-white/10' : 'border-slate-300 text-slate-700 hover:bg-slate-100'
                } shrink-0">${ui.isLoggedIn ? 'Sign Out' : 'Sign In'}</button>
              </div>`
        }
      </div>
    </aside>
  `;
}

function renderDashboardView(): string {
  const activeJobs = appData.jobs.filter((j) => j.status === 'active').length;
  const inactiveJobs = appData.jobs.filter((j) => j.status === 'inactive').length;
  const totalApps = appData.applications.length;
  const interviews = appData.applications.filter((a) => {
    const job = getJobById(a.jobId);
    const stage = findWorkflowStage(resolveJobWorkflow(appData, job), a.status, appData.settings.defaultWorkflow);
    return stage.requiresInterview || a.status === 'interview_scheduled';
  }).length;
  const offers = appData.applications.filter((a) => {
    const job = getJobById(a.jobId);
    const stage = findWorkflowStage(resolveJobWorkflow(appData, job), a.status, appData.settings.defaultWorkflow);
    return stage.requiresOfferApproval && stage.type !== 'hired';
  }).length;
  const hired = appData.applications.filter((a) => {
    const job = getJobById(a.jobId);
    const stage = findWorkflowStage(resolveJobWorkflow(appData, job), a.status, appData.settings.defaultWorkflow);
    return stage.type === 'hired' || a.status === 'hired';
  }).length;

  const recentApps = [...appData.applications].sort((a, b) => b.id - a.id).slice(0, 6);
  const topJobs = [...appData.jobs]
    .map((j) => ({ job: j, count: getApplicantCount(j.id) }))
    .sort((a, b) => b.count - a.count);
  const funnelStages = getPipelineStages(appData.settings.defaultWorkflow);

  return `
    <div class="space-y-8">
      <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
          <h1 class="font-display text-2xl font-bold tracking-tight text-slate-900">Recruitment Dashboard</h1>
          <p class="text-sm text-slate-500 mt-1">${esc(appData.settings.companyName)} · Live overview of job openings, OTP-verified applicants, and workflow progress.</p>
        </div>
        <button type="button" data-nav="laravel_code" class="text-xs font-medium text-blue-700 hover:underline whitespace-nowrap">
          Inspect ${LARAVEL_FILES.length} Laravel + MySQL source files &rarr;
        </button>
      </div>

      <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white border border-slate-200 rounded-lg p-5">
          <div class="text-xs font-medium text-slate-500">Active Job Openings</div>
          <div class="mt-2 text-2xl font-bold font-mono tabular-nums text-slate-900">${activeJobs}</div>
          <div class="mt-1 text-xs text-slate-500">${inactiveJobs} inactive · ${appData.jobs.length} total</div>
        </div>
        <div class="bg-white border border-slate-200 rounded-lg p-5">
          <div class="text-xs font-medium text-slate-500">Total Applicants</div>
          <div class="mt-2 text-2xl font-bold font-mono tabular-nums text-slate-900">${totalApps}</div>
          <div class="mt-1 text-xs text-slate-500">${appData.applications.filter((a) => a.mobileVerified).length} mobile OTP verified</div>
        </div>
        <div class="bg-white border border-slate-200 rounded-lg p-5">
          <div class="text-xs font-medium text-slate-500">Interviews &amp; Offers</div>
          <div class="mt-2 text-2xl font-bold font-mono tabular-nums text-slate-900">${interviews}</div>
          <div class="mt-1 text-xs text-slate-500">${offers} formal offers extended</div>
        </div>
        <div class="bg-white border border-slate-200 rounded-lg p-5">
          <div class="text-xs font-medium text-slate-500">Candidates Hired</div>
          <div class="mt-2 text-2xl font-bold font-mono tabular-nums text-emerald-700">${hired}</div>
          <div class="mt-1 text-xs text-slate-500">${appData.roles.length} RBAC roles active</div>
        </div>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 bg-white border border-slate-200 rounded-lg overflow-hidden">
          <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
            <h2 class="font-display text-base font-semibold text-slate-900">Recent Applications</h2>
            <button type="button" data-nav="applications" class="text-xs font-medium text-blue-700 hover:underline">View all applications</button>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
              <thead class="bg-slate-50 text-xs text-slate-500 border-b border-slate-200">
                <tr>
                  <th class="px-6 py-3 font-medium">Candidate</th>
                  <th class="px-4 py-3 font-medium">Position</th>
                  <th class="px-4 py-3 font-medium">Stage</th>
                  <th class="px-6 py-3 font-medium text-right">Submitted</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-200">
                ${recentApps
                  .map((app) => {
                    const job = getJobById(app.jobId);
                    const stage = findWorkflowStage(
                      resolveJobWorkflow(appData, job),
                      app.status,
                      appData.settings.defaultWorkflow
                    );
                    return `
                      <tr class="hover:bg-slate-50">
                        <td class="px-6 py-3">
                          <button type="button" data-open-app="${app.id}" class="font-medium text-slate-900 hover:text-blue-700 text-left">${esc(app.fullName)}</button>
                          <div class="font-mono text-xs text-slate-500 tabular-nums">${esc(app.trackingCode)}</div>
                        </td>
                        <td class="px-4 py-3 text-slate-700">${esc(job?.title ?? 'Unknown')}</td>
                        <td class="px-4 py-3 text-xs font-medium ${toneTextClass(getStageTone(stage))}">${esc(stage.label)}</td>
                        <td class="px-6 py-3 text-right font-mono text-xs text-slate-500 tabular-nums">${esc(app.createdAt)}</td>
                      </tr>
                    `;
                  })
                  .join('')}
              </tbody>
            </table>
          </div>
        </div>

        <div class="bg-white border border-slate-200 rounded-lg p-6">
          <div class="flex items-center justify-between gap-2 mb-4">
            <h2 class="font-display text-base font-semibold text-slate-900">Hiring Workflow Funnel</h2>
            <button type="button" data-open-settings-tab="workflow" class="text-[11px] font-medium text-blue-700 hover:underline">Configure</button>
          </div>
          <div class="space-y-3.5">
            ${funnelStages
              .map((stage) => {
                const count = appData.applications.filter((a) => a.status === stage.key).length;
                const pct = totalApps > 0 ? Math.round((count / totalApps) * 100) : 0;
                return `
                  <div>
                    <div class="flex items-center justify-between text-xs mb-1">
                      <span class="text-slate-700 font-medium">${esc(stage.label)}</span>
                      <span class="font-mono tabular-nums text-slate-900">${count}</span>
                    </div>
                    <div class="h-2 bg-slate-100 rounded overflow-hidden">
                      <div class="h-full bg-blue-700" style="width: ${pct}%"></div>
                    </div>
                  </div>
                `;
              })
              .join('')}
          </div>

          <div class="mt-6 pt-5 border-t border-slate-200">
            <h3 class="text-xs font-semibold text-slate-700 mb-3">Openings by Applicant Volume</h3>
            <div class="space-y-2.5">
              ${topJobs
                .map(
                  ({ job, count }) => `
                  <div class="flex items-center justify-between gap-2 text-xs">
                    <span class="text-slate-700 truncate">${esc(job.title)}</span>
                    <span class="font-mono tabular-nums text-slate-900 shrink-0">${count} · <span class="${job.status === 'active' ? 'text-emerald-700' : 'text-slate-400'}">${job.status === 'active' ? 'Active' : 'Inactive'}</span></span>
                  </div>
                `
                )
                .join('')}
            </div>
          </div>
        </div>
      </div>
    </div>
  `;
}

function renderJobsView(): string {
  const term = ui.jobSearch.trim().toLowerCase();
  const filtered = appData.jobs.filter((job) => {
    if (ui.jobStatusFilter !== 'all' && job.status !== ui.jobStatusFilter) return false;
    if (term && !`${job.title} ${job.department} ${job.code} ${job.location}`.toLowerCase().includes(term)) {
      return false;
    }
    return true;
  });

  const canEdit = hasPermission(appData, 'jobs.edit');
  const canToggle = hasPermission(appData, 'jobs.toggle_status');
  const canDelete = hasPermission(appData, 'jobs.delete');

  return `
    <div class="space-y-6">
      <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
          <h1 class="font-display text-2xl font-bold tracking-tight text-slate-900">Jobs Module</h1>
          <p class="text-sm text-slate-500 mt-1">Create openings, toggle active/inactive publishing visibility, and track applicant counts.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <input type="text" id="job-search-input" value="${esc(ui.jobSearch)}" placeholder="Search title, code, department..." class="px-3 py-2 border border-slate-300 bg-white rounded-md text-sm w-60" />
          <div class="flex items-center gap-1 p-1 bg-slate-200/70 rounded-md">
            ${(['all', 'active', 'inactive'] as const)
              .map(
                (st) => `
              <button type="button" data-job-filter="${st}" class="px-3 py-1 text-xs font-medium rounded transition-colors whitespace-nowrap ${
                  ui.jobStatusFilter === st ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600 hover:text-slate-900'
                }">${st === 'all' ? 'All' : st === 'active' ? 'Active' : 'Inactive'}</button>
            `
              )
              .join('')}
          </div>
        </div>
      </div>

      <div class="bg-white border border-slate-200 rounded-lg overflow-hidden">
        <div class="overflow-x-auto">
          <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs text-slate-500 border-b border-slate-200">
              <tr>
                <th class="px-6 py-3 font-medium">Job Position</th>
                <th class="px-4 py-3 font-medium">Department · Location</th>
                <th class="px-4 py-3 font-medium">Status</th>
                <th class="px-4 py-3 font-medium text-right">Openings</th>
                <th class="px-4 py-3 font-medium text-right">Applicants</th>
                <th class="px-6 py-3 font-medium text-right">Actions</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
              ${
                filtered.length === 0
                  ? `<tr><td colspan="6" class="px-6 py-10 text-center text-slate-500">No job postings match the current filter.</td></tr>`
                  : filtered
                      .map((job) => {
                        const applicantCount = getApplicantCount(job.id);
                        const wfStages = resolveJobWorkflow(appData, job);
                        const usesCustom = !job.useDefaultWorkflow && Array.isArray(job.customWorkflow) && job.customWorkflow.length >= 2;
                        const linkedForm = resolveJobApplicationForm(appData, job);
                        return `
                          <tr class="hover:bg-slate-50">
                            <td class="px-6 py-4">
                              <div class="font-medium text-slate-900">${esc(job.title)}</div>
                              <div class="text-xs text-slate-500 mt-0.5 flex flex-wrap items-center gap-2">
                                <span class="font-mono">${esc(job.code)}</span>
                                <span>·</span>
                                <span>${esc(employmentLabel(job.employmentType))}</span>
                                <span>·</span>
                                <span>${esc(workModeLabel(job.workMode))}</span>
                                <span>·</span>
                                <span class="${usesCustom ? 'text-blue-700 font-medium' : 'text-slate-500'}">
                                  ${usesCustom ? `Custom Workflow (${getPipelineStages(wfStages).length} stages)` : 'Default Workflow'}
                                </span>
                                <span>·</span>
                                <span class="text-slate-600">Form: ${esc(linkedForm?.name ?? 'Default Application Form')}</span>
                              </div>
                            </td>
                            <td class="px-4 py-4 text-slate-600">${esc(job.department)} · ${esc(job.location)}</td>
                            <td class="px-4 py-4 text-xs font-semibold ${job.status === 'active' ? 'text-emerald-700' : 'text-slate-500'}">
                              ${job.status === 'active' ? 'Active' : 'Inactive'}
                            </td>
                            <td class="px-4 py-4 text-right font-mono tabular-nums text-slate-700">${job.openings}</td>
                            <td class="px-4 py-4 text-right font-mono tabular-nums font-semibold">
                              <button type="button" data-filter-apps-by-job="${job.id}" class="text-blue-700 hover:underline">${applicantCount}</button>
                            </td>
                            <td class="px-6 py-4 text-right whitespace-nowrap space-x-3">
                              ${
                                canToggle
                                  ? `<button type="button" data-toggle-job="${job.id}" class="text-xs font-medium text-slate-700 hover:text-slate-900 hover:underline">${job.status === 'active' ? 'Set Inactive' : 'Set Active'}</button>`
                                  : ''
                              }
                              ${
                                canEdit
                                  ? `<button type="button" data-edit-job="${job.id}" class="text-xs font-medium text-blue-700 hover:underline">Edit</button>`
                                  : ''
                              }
                              ${
                                canDelete
                                  ? `<button type="button" data-delete-job="${job.id}" class="text-xs font-medium text-red-700 hover:underline">Delete</button>`
                                  : ''
                              }
                            </td>
                          </tr>
                        `;
                      })
                      .join('')
              }
            </tbody>
          </table>
        </div>
      </div>
    </div>
  `;
}

function renderJobFormView(): string {
  const existing = ui.editingJobId ? getJobById(ui.editingJobId) : undefined;
  const activeForms = appData.forms.filter((f) => f.status === 'active');
  const defaultAppFormId = activeForms.find((f) => f.slug === 'job-application')?.id ?? null;
  const selectedAppFormId = existing ? (existing.applicationFormId ?? defaultAppFormId) : defaultAppFormId;
  const selectedAppForm = selectedAppFormId ? activeForms.find((f) => f.id === selectedAppFormId) : undefined;
  return `
    <div class="max-w-3xl">
      <div class="mb-6 flex items-center justify-between">
        <div>
          <h1 class="font-display text-2xl font-bold tracking-tight text-slate-900">${existing ? `Edit ${esc(existing.title)}` : 'Create Job Opening'}</h1>
          <p class="text-sm text-slate-500 mt-1">Active openings appear immediately on the public careers portal.</p>
        </div>
        <button type="button" data-nav="jobs" class="text-xs font-medium text-slate-600 hover:text-slate-900">&larr; Back to Jobs</button>
      </div>

      <form id="job-editor-form" class="bg-white border border-slate-200 rounded-lg p-6 space-y-5">
        <div>
          <label class="block text-xs font-medium text-slate-700 mb-1">Job Title</label>
          <input type="text" name="title" value="${esc(existing?.title ?? '')}" required placeholder="e.g. Staff PHP / Laravel Engineer" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Department</label>
            <input type="text" name="department" value="${esc(existing?.department ?? '')}" required placeholder="Engineering" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Location</label>
            <input type="text" name="location" value="${esc(existing?.location ?? '')}" required placeholder="Austin, TX" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
        </div>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Employment Type</label>
            <select name="employmentType" class="w-full px-3 py-2 border border-slate-300 bg-white rounded-md text-sm">
              <option value="full_time" ${existing?.employmentType === 'full_time' ? 'selected' : ''}>Full Time</option>
              <option value="part_time" ${existing?.employmentType === 'part_time' ? 'selected' : ''}>Part Time</option>
              <option value="contract" ${existing?.employmentType === 'contract' ? 'selected' : ''}>Contract</option>
              <option value="internship" ${existing?.employmentType === 'internship' ? 'selected' : ''}>Internship</option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Work Mode</label>
            <select name="workMode" class="w-full px-3 py-2 border border-slate-300 bg-white rounded-md text-sm">
              <option value="hybrid" ${existing?.workMode === 'hybrid' ? 'selected' : ''}>Hybrid</option>
              <option value="onsite" ${existing?.workMode === 'onsite' ? 'selected' : ''}>On-site</option>
              <option value="remote" ${existing?.workMode === 'remote' ? 'selected' : ''}>Remote</option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Openings</label>
            <input type="number" name="openings" min="1" max="100" value="${existing?.openings ?? 1}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Status</label>
            <select name="status" class="w-full px-3 py-2 border border-slate-300 bg-white rounded-md text-sm">
              <option value="active" ${(existing?.status ?? 'active') === 'active' ? 'selected' : ''}>Active</option>
              <option value="inactive" ${existing?.status === 'inactive' ? 'selected' : ''}>Inactive</option>
            </select>
          </div>
        </div>
        <div>
          <label class="block text-xs font-medium text-slate-700 mb-1">Compensation Range</label>
          <input type="text" name="salaryRange" value="${esc(existing?.salaryRange ?? '')}" placeholder="$115,000 - $140,000" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
        </div>
        <div>
          <label class="block text-xs font-medium text-slate-700 mb-1">Short Summary</label>
          <textarea name="summary" rows="2" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">${esc(existing?.summary ?? '')}</textarea>
        </div>
        <div>
          <label class="block text-xs font-medium text-slate-700 mb-1">Role Description</label>
          <textarea name="description" rows="4" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">${esc(existing?.description ?? '')}</textarea>
        </div>
        <div>
          <label class="block text-xs font-medium text-slate-700 mb-1">Requirements</label>
          <textarea name="requirements" rows="4" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">${esc(existing?.requirements ?? '')}</textarea>
        </div>

        <div class="pt-5 border-t border-slate-200 space-y-3">
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
              <h2 class="font-display text-sm font-semibold text-slate-900">Job Application Form</h2>
              <p class="text-xs text-slate-500 mt-0.5">Choose which HRMS application form candidates fill out when applying for this job, including its custom fields, confirmations, notifications, and post-submission workflow.</p>
            </div>
            <button type="button" data-action="go-view" data-view="forms" class="text-xs font-medium text-blue-700 hover:underline whitespace-nowrap">Manage Forms &rarr;</button>
          </div>

          <div>
            <label for="preview-job-application-form-select" class="block text-xs font-medium text-slate-700 mb-1">Select Application Form</label>
            <select id="preview-job-application-form-select" name="applicationFormId" class="w-full px-3 py-2 border border-slate-300 bg-white rounded-md text-sm">
              <option value="">System Default (Standard Job Application Form)</option>
              ${activeForms
                .map(
                  (f) => `<option value="${f.id}" ${selectedAppFormId === f.id ? 'selected' : ''}>${esc(f.name)} (${esc(f.category.replace('_', ' '))} · ${f.fields.length} fields · ${f.workflow.steps.length} workflow steps)</option>`
                )
                .join('')}
            </select>
          </div>

          <div id="preview-job-form-summary" class="rounded-md border border-slate-200 bg-slate-50 px-4 py-3 text-xs text-slate-600 flex flex-wrap items-center justify-between gap-2">
            <span>${
              selectedAppForm
                ? `${esc(selectedAppForm.name)} — ${esc(selectedAppForm.description || 'Custom HRMS form')} (${selectedAppForm.fields.length} fields, ${selectedAppForm.confirmations.length} confirmations, ${selectedAppForm.notifications.length} notifications, ${selectedAppForm.workflow.steps.length} workflow steps).`
                : 'Using the system default Job Application Form with built-in candidate fields.'
            }</span>
            ${
              selectedAppForm
                ? `<button type="button" data-action="open-form-settings" data-form-id="${selectedAppForm.id}" data-tab="submission" class="font-medium text-blue-700 hover:underline whitespace-nowrap">Configure Selected Form &rarr;</button>`
                : ''
            }
          </div>
        </div>

        <div class="pt-5 border-t border-slate-200 space-y-4">
          <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
              <h2 class="font-display text-sm font-semibold text-slate-900">Application Workflow</h2>
              <p class="text-xs text-slate-500 mt-0.5">Use your organization&rsquo;s default application workflow or disable it to configure a custom hiring pipeline for this job posting.</p>
            </div>
            <label class="inline-flex items-center gap-2.5 px-3 py-2 rounded-md border border-slate-200 bg-slate-50 cursor-pointer shrink-0">
              <input type="checkbox" id="preview-use-default-workflow" name="useDefaultWorkflow" ${ui.jobUseDefaultWorkflow ? 'checked' : ''} class="rounded border-slate-300" />
              <span class="text-xs font-semibold text-slate-800">Use Default Workflow</span>
            </label>
          </div>

          <div id="preview-job-default-workflow-box" class="${ui.jobUseDefaultWorkflow ? '' : 'hidden'} rounded-md border border-slate-200 bg-slate-50 p-4 space-y-2.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <span class="text-xs font-medium text-slate-700">Active Default Workflow (inherited from Settings)</span>
              <button type="button" data-open-settings-tab="workflow" class="text-xs font-medium text-blue-700 hover:underline">Manage Default Workflow &rarr;</button>
            </div>
            <div class="flex flex-wrap items-center gap-1.5">
              ${renderWorkflowPipelineBadges(appData.settings.defaultWorkflow)}
            </div>
          </div>

          <div id="preview-job-custom-workflow-box" class="${ui.jobUseDefaultWorkflow ? 'hidden' : ''} space-y-2">
            <div class="text-xs text-blue-800 bg-blue-50 border border-blue-200 rounded-md px-3.5 py-2.5">
              Custom Workflow enabled for this job. Add, rename, reorder, or remove stages below.
            </div>
            ${renderPreviewWorkflowBuilder('job', ui.jobWorkflowDraft, true, 'Copy from Default Workflow')}
          </div>
        </div>

        <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-200">
          <button type="button" data-nav="jobs" class="px-4 py-2 text-sm text-slate-600 hover:text-slate-900">Cancel</button>
          <button type="submit" class="px-5 py-2 bg-blue-700 text-white text-sm font-medium rounded-md hover:bg-blue-800">${existing ? 'Update Job' : 'Publish Job'}</button>
        </div>
      </form>
    </div>
  `;
}

function renderApplicationsView(): string {
  const term = ui.appSearch.trim().toLowerCase();
  const filtered = appData.applications.filter((app) => {
    if (ui.appJobFilter && String(app.jobId) !== ui.appJobFilter) return false;
    if (ui.appStatusFilter && app.status !== ui.appStatusFilter) return false;
    if (
      term &&
      !`${app.fullName} ${app.email} ${app.trackingCode} ${app.mobileNumber}`.toLowerCase().includes(term)
    ) {
      return false;
    }
    return true;
  });

  return `
    <div class="space-y-6">
      <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
          <h1 class="font-display text-2xl font-bold tracking-tight text-slate-900">Applications Workflow</h1>
          <p class="text-sm text-slate-500 mt-1">Inspect OTP-verified candidates and progress them through enforced recruitment stages.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <input type="text" id="app-search-input" value="${esc(ui.appSearch)}" placeholder="Name, tracking ID, phone..." class="px-3 py-2 border border-slate-300 bg-white rounded-md text-sm w-52" />
          <select id="app-job-filter" class="px-3 py-2 border border-slate-300 bg-white rounded-md text-sm">
            <option value="">All Jobs</option>
            ${appData.jobs
              .map(
                (j) => `<option value="${j.id}" ${ui.appJobFilter === String(j.id) ? 'selected' : ''}>${esc(j.title)}</option>`
              )
              .join('')}
          </select>
          <select id="app-status-filter" class="px-3 py-2 border border-slate-300 bg-white rounded-md text-sm">
            <option value="">All Workflow Stages</option>
            ${getAllDistinctStageOptions(appData)
              .map(
                (st) =>
                  `<option value="${esc(st.key)}" ${ui.appStatusFilter === st.key ? 'selected' : ''}>${esc(st.label)}</option>`
              )
              .join('')}
          </select>
        </div>
      </div>

      <div class="bg-white border border-slate-200 rounded-lg overflow-hidden">
        <div class="overflow-x-auto">
          <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs text-slate-500 border-b border-slate-200">
              <tr>
                <th class="px-6 py-3 font-medium">Candidate</th>
                <th class="px-4 py-3 font-medium">Job Position</th>
                <th class="px-4 py-3 font-medium">Mobile Verification</th>
                <th class="px-4 py-3 font-medium">Workflow Stage</th>
                <th class="px-6 py-3 font-medium text-right">Action</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
              ${
                filtered.length === 0
                  ? `<tr><td colspan="5" class="px-6 py-10 text-center text-slate-500">No applications match your current filter.</td></tr>`
                  : filtered
                      .map((app) => {
                        const job = getJobById(app.jobId);
                        const wfStages = resolveJobWorkflow(appData, job);
                        const stage = findWorkflowStage(wfStages, app.status, appData.settings.defaultWorkflow);
                        const usesCustom = job && !job.useDefaultWorkflow && Array.isArray(job.customWorkflow) && job.customWorkflow.length >= 2;
                        return `
                          <tr class="hover:bg-slate-50">
                            <td class="px-6 py-4">
                              <div class="font-medium text-slate-900">${esc(app.fullName)}</div>
                              <div class="text-xs text-slate-500 mt-0.5"><span class="font-mono">${esc(app.trackingCode)}</span> · ${esc(app.email)}</div>
                            </td>
                            <td class="px-4 py-4 text-slate-700">
                              <div>${esc(job?.title ?? 'Unknown')}</div>
                              ${usesCustom ? '<div class="text-[11px] text-blue-700">Custom Workflow</div>' : ''}
                            </td>
                            <td class="px-4 py-4 text-xs">
                              <div class="font-mono text-slate-800">${esc(app.mobileNumber)}</div>
                              <div class="${app.mobileVerified ? 'text-emerald-700' : 'text-amber-700'}">${app.mobileVerified ? 'Firebase OTP Verified' : 'Not Verified'}</div>
                            </td>
                            <td class="px-4 py-4 text-xs font-semibold ${toneTextClass(getStageTone(stage))}">${esc(stage.label)}</td>
                            <td class="px-6 py-4 text-right whitespace-nowrap space-x-3">
                              <button type="button" data-track-code="${esc(app.trackingCode)}" class="text-xs text-slate-600 hover:text-slate-900 hover:underline">Live Tracker</button>
                              <button type="button" data-open-app="${app.id}" class="text-xs font-medium text-blue-700 hover:underline">Manage Workflow</button>
                            </td>
                          </tr>
                        `;
                      })
                      .join('')
              }
            </tbody>
          </table>
        </div>
      </div>
    </div>
  `;
}

function renderApplicationDetailView(): string {
  const app = appData.applications.find((a) => a.id === ui.selectedApplicationId);
  if (!app) {
    ui.view = 'applications';
    return renderApplicationsView();
  }
  const job = getJobById(app.jobId);
  const wfStages = resolveJobWorkflow(appData, job);
  const pipelineStages = getPipelineStages(wfStages);
  const currentStage = findWorkflowStage(wfStages, app.status, appData.settings.defaultWorkflow);
  const currentStepIdx = getStageStepIndex(wfStages, app.status);
  const usesCustom = job && !job.useDefaultWorkflow && Array.isArray(job.customWorkflow) && job.customWorkflow.length >= 2;
  const canUpdate = hasPermission(appData, 'applications.update_status');
  const canApproveOffer = hasPermission(appData, 'applications.approve_offer');

  const allowedTransitions = getAllowedTransitions(wfStages, app.status, appData.settings.defaultWorkflow).filter(
    (nextStage) => !(nextStage.requiresOfferApproval && !canApproveOffer)
  );

  return `
    <div class="space-y-6">
      <div class="flex items-center justify-between">
        <button type="button" data-nav="applications" class="text-xs font-medium text-blue-700 hover:underline">&larr; Back to Applications</button>
        <button type="button" data-track-code="${esc(app.trackingCode)}" class="px-3 py-1.5 border border-slate-300 bg-white text-xs font-medium text-slate-700 rounded-md hover:bg-slate-50">
          Open Candidate Real-Time Tracker (${esc(app.trackingCode)})
        </button>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-6">
          <div class="bg-white border border-slate-200 rounded-lg p-6">
            <div class="flex items-start justify-between gap-4 border-b border-slate-200 pb-4 mb-5">
              <div>
                <h1 class="font-display text-xl font-bold text-slate-900">${esc(app.fullName)}</h1>
                <p class="text-sm text-slate-600 mt-0.5">
                  ${esc(job?.title ?? 'Unknown Role')} · <span class="font-mono text-xs">${esc(app.trackingCode)}</span>
                  · <span class="text-xs ${usesCustom ? 'text-blue-700 font-medium' : 'text-slate-500'}">${usesCustom ? 'Custom Job Workflow' : 'Default Workflow'}</span>
                </p>
              </div>
              <div class="text-right">
                <div class="text-xs text-slate-500">Current Workflow Stage</div>
                <div class="text-sm font-semibold ${toneTextClass(getStageTone(currentStage))}">${esc(currentStage.label)}</div>
              </div>
            </div>

            <ol class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-6 gap-2 mb-6">
              ${pipelineStages
                .map((st, idx) => {
                  const reached = currentStepIdx >= idx && currentStepIdx !== -1;
                  return `
                    <li class="border rounded-md p-2 text-xs ${
                      reached
                        ? 'border-blue-700 bg-blue-50 text-blue-900 font-semibold'
                        : 'border-slate-200 bg-slate-50 text-slate-500'
                    }">
                      <div class="font-mono text-[10px]">${String(idx + 1).padStart(2, '0')}</div>
                      <div class="truncate mt-0.5">${esc(st.label)}</div>
                    </li>
                  `;
                })
                .join('')}
            </ol>

            ${(() => {
              const appAttachments = resolveApplicationAttachmentItems(app);
              const resumeAtt = appAttachments.find((a) => a.key === 'resume');
              const linkedWfEntry =
                appData.formEntries.find((e) => e.data?.tracking_code === app.trackingCode) ??
                appData.formEntries.find(
                  (e) =>
                    e.submitterEmail.toLowerCase() === app.email.toLowerCase() &&
                    appData.forms.find((f) => f.id === e.formId)?.slug === 'job-application'
                );

              return `
                ${
                  linkedWfEntry
                    ? `<div class="mb-5 p-3.5 rounded-md border border-indigo-200 bg-indigo-50/70 flex flex-wrap items-center justify-between gap-3 text-xs">
                        <div>
                          <span class="font-semibold text-indigo-950">Automated Post-Submission Workflow (${esc(linkedWfEntry.entryCode)})</span>
                          <span class="text-indigo-800 ml-1">&middot; ${esc(linkedWfEntry.currentStepName || linkedWfEntry.workflowStatus)}</span>
                        </div>
                        <button type="button" data-action="open-workflow-detail" data-entry-id="${linkedWfEntry.id}" class="font-semibold text-indigo-700 hover:underline whitespace-nowrap">Open Workflow Details &rarr;</button>
                      </div>`
                    : ''
                }
                <dl class="grid grid-cols-2 gap-4 text-sm">
                  <div>
                    <dt class="text-xs text-slate-500">Email Address</dt>
                    <dd class="font-medium text-slate-900 mt-0.5">${esc(app.email)}</dd>
                  </div>
                  <div>
                    <dt class="text-xs text-slate-500">Mobile (Firebase OTP)</dt>
                    <dd class="font-mono text-slate-900 mt-0.5">
                      ${esc(app.mobileNumber)}
                      <span class="font-sans text-xs ${app.mobileVerified ? 'text-emerald-700' : 'text-amber-700'}">(${app.mobileVerified ? 'Verified' : 'Unverified'})</span>
                    </dd>
                  </div>
                  <div>
                    <dt class="text-xs text-slate-500">Portfolio / LinkedIn URL</dt>
                    <dd class="text-slate-900 mt-0.5 truncate">
                      ${
                        app.portfolioUrl
                          ? `<a href="${esc(app.portfolioUrl)}" target="_blank" rel="noopener noreferrer" class="text-blue-700 hover:underline">${esc(app.portfolioUrl)}</a>`
                          : '<span class="text-slate-400">Not provided</span>'
                      }
                    </dd>
                  </div>
                  <div>
                    <dt class="text-xs text-slate-500">Resume / CV</dt>
                    <dd class="text-slate-900 mt-0.5">
                      ${
                        resumeAtt?.hasFile
                          ? `<div class="flex flex-wrap items-center gap-2">
                              <span class="font-mono text-xs text-slate-700 truncate">${esc(resumeAtt.filename)}</span>
                              <button type="button" data-action="view-app-attachment" data-app-id="${app.id}" data-field="resume"
                                class="px-2 py-0.5 rounded border border-blue-200 bg-blue-50 text-[11px] font-medium text-blue-700 hover:bg-blue-100">View</button>
                              <button type="button" data-action="download-app-attachment" data-app-id="${app.id}" data-field="resume"
                                class="px-2 py-0.5 rounded border border-slate-300 bg-white text-[11px] font-medium text-slate-700 hover:bg-slate-100">Download</button>
                            </div>`
                          : '<span class="text-slate-400">Not uploaded</span>'
                      }
                    </dd>
                  </div>
                  ${
                    app.interviewAt
                      ? `<div class="col-span-2 pt-2 border-t border-slate-100">
                          <dt class="text-xs text-slate-500">Scheduled Interview</dt>
                          <dd class="text-slate-900 mt-0.5 font-medium">${esc(app.interviewAt.replace('T', ' '))} ${app.interviewLocation ? `· ${esc(app.interviewLocation)}` : ''}</dd>
                        </div>`
                      : ''
                  }
                </dl>

                ${
                  app.coverLetter
                    ? `<div class="mt-5 pt-5 border-t border-slate-200">
                        <div class="text-xs font-medium text-slate-500 mb-1.5">Candidate Statement</div>
                        <p class="text-sm text-slate-700 whitespace-pre-line">${esc(app.coverLetter)}</p>
                      </div>`
                    : ''
                }

                ${
                  appAttachments.length > 0
                    ? `<div class="mt-5 pt-5 border-t border-slate-200">
                        <div class="text-xs font-semibold uppercase tracking-wide text-slate-500 mb-3">Application Attachments &amp; Form Files</div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                          ${appAttachments
                            .map(
                              (att) => `
                            <div class="border border-slate-200 rounded-md p-3 bg-slate-50/60 space-y-2">
                              <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-semibold text-slate-800">${esc(att.label)}</span>
                                ${
                                  att.hasFile && att.sizeLabel
                                    ? `<span class="text-[11px] font-mono text-slate-500">${esc(att.sizeLabel)}</span>`
                                    : !att.hasFile
                                      ? '<span class="text-[11px] text-slate-400">Not uploaded</span>'
                                      : ''
                                }
                              </div>
                              ${
                                att.hasFile
                                  ? `<div class="font-mono text-xs text-slate-700 truncate">${esc(att.filename)}</div>
                                     ${
                                       att.meta?.dataUrl && att.meta.mimeType.startsWith('image/')
                                         ? `<button type="button" data-action="view-app-attachment" data-app-id="${app.id}" data-field="${esc(att.key)}" class="block w-full text-left">
                                             <img src="${esc(att.meta.dataUrl)}" alt="${esc(att.filename)}" class="max-h-32 w-full object-contain rounded border border-slate-200 bg-white p-1" />
                                           </button>`
                                         : ''
                                     }
                                     <div class="flex items-center gap-2">
                                       <button type="button" data-action="view-app-attachment" data-app-id="${app.id}" data-field="${esc(att.key)}"
                                         class="px-2.5 py-1 rounded border border-blue-200 bg-blue-50 text-xs font-medium text-blue-700 hover:bg-blue-100">View File</button>
                                       <button type="button" data-action="download-app-attachment" data-app-id="${app.id}" data-field="${esc(att.key)}"
                                         class="px-2.5 py-1 rounded border border-slate-300 bg-white text-xs font-medium text-slate-700 hover:bg-slate-100">Download</button>
                                     </div>`
                                  : '<div class="text-xs text-slate-400 italic">No file uploaded</div>'
                              }
                            </div>
                          `
                            )
                            .join('')}
                        </div>
                      </div>`
                    : ''
                }
              `;
            })()}
          </div>

          <div class="bg-white border border-slate-200 rounded-lg p-6">
            <h2 class="font-display text-base font-semibold text-slate-900 mb-4">Workflow Audit Trail</h2>
            <ol class="space-y-4">
              ${app.history
                .map((h) => {
                  const st = findWorkflowStage(wfStages, h.toStatus, appData.settings.defaultWorkflow);
                  return `
                    <li class="border-b border-slate-100 pb-3 last:border-0 last:pb-0">
                      <div class="flex items-center justify-between text-xs">
                        <span class="font-semibold text-slate-900">${esc(st.label)}</span>
                        <span class="font-mono text-slate-500 tabular-nums">${esc(h.timestamp)}</span>
                      </div>
                      <p class="text-sm text-slate-600 mt-1">${esc(h.notes)}</p>
                      <div class="text-xs text-slate-400 mt-1">
                        By ${esc(h.actor)} · ${h.visibleToCandidate ? 'Visible in real-time tracker' : 'Internal HR note'}
                      </div>
                    </li>
                  `;
                })
                .join('')}
            </ol>
          </div>
        </div>

        <div class="bg-white border border-slate-200 rounded-lg p-6 h-fit">
          <h2 class="font-display text-base font-semibold text-slate-900">Advance Application Workflow</h2>
          <p class="text-xs text-slate-500 mt-1 mb-4">Enforced state machine: only valid next stages from <strong>${esc(currentStage.label)}</strong> are permitted.</p>

          ${
            !canUpdate
              ? `<div class="p-4 border border-amber-200 bg-amber-50 text-amber-800 text-xs rounded-md">Your current role (${esc(getActiveRole(appData).name)}) has read-only access to applications. Switch role in sidebar to update workflow.</div>`
              : allowedTransitions.length === 0
                ? `<div class="p-4 border border-slate-200 bg-slate-50 text-slate-600 text-sm rounded-md">This application is in a terminal workflow stage (${esc(currentStage.label)}).</div>`
                : `
                  <form id="workflow-transition-form" data-app-id="${app.id}" class="space-y-4">
                    <div>
                      <label class="block text-xs font-medium text-slate-700 mb-1">Transition To Stage</label>
                      <select name="toStatus" required class="w-full px-3 py-2 border border-slate-300 bg-white rounded-md text-sm">
                        ${allowedTransitions
                          .map((nextStage) => `<option value="${esc(nextStage.key)}">${esc(nextStage.label)}</option>`)
                          .join('')}
                      </select>
                    </div>
                    <div>
                      <label class="block text-xs font-medium text-slate-700 mb-1">Interview Date &amp; Time (optional)</label>
                      <input type="datetime-local" name="interviewAt" value="${esc(app.interviewAt ?? '')}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
                    </div>
                    <div>
                      <label class="block text-xs font-medium text-slate-700 mb-1">Interview Room / Meeting Link</label>
                      <input type="text" name="interviewLocation" value="${esc(app.interviewLocation ?? '')}" placeholder="Conference Room B or Video Link" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
                    </div>
                    <div>
                      <label class="block text-xs font-medium text-slate-700 mb-1">Workflow Notes</label>
                      <textarea name="notes" rows="3" placeholder="Enter panel feedback or next steps..." class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm"></textarea>
                    </div>
                    <label class="flex items-center gap-2 text-xs text-slate-600">
                      <input type="checkbox" name="visibleToCandidate" checked class="rounded border-slate-300" />
                      Publish update to candidate's real-time tracker
                    </label>
                    <button type="submit" class="w-full py-2.5 px-4 bg-blue-700 text-white text-sm font-medium rounded-md hover:bg-blue-800">
                      Update Workflow Stage
                    </button>
                  </form>
                `
          }
        </div>
      </div>
    </div>
  `;
}

function renderRolesView(): string {
  const canEdit = hasPermission(appData, 'roles.edit');
  const canDelete = hasPermission(appData, 'roles.delete');

  return `
    <div class="space-y-6">
      <div>
        <h1 class="font-display text-2xl font-bold tracking-tight text-slate-900">Roles &amp; Permissions (RBAC)</h1>
        <p class="text-sm text-slate-500 mt-1">Manage granular module permissions enforced by Laravel middleware across the HRMS.</p>
      </div>

      <div class="bg-white border border-slate-200 rounded-lg overflow-hidden">
        <div class="overflow-x-auto">
          <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 text-xs text-slate-500 border-b border-slate-200">
              <tr>
                <th class="px-6 py-3 font-medium">Role Name</th>
                <th class="px-4 py-3 font-medium">Description</th>
                <th class="px-4 py-3 font-medium text-right">Permissions</th>
                <th class="px-4 py-3 font-medium text-right">Assigned Staff</th>
                <th class="px-6 py-3 font-medium text-right">Actions</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-200">
              ${appData.roles
                .map(
                  (role) => `
                  <tr class="hover:bg-slate-50">
                    <td class="px-6 py-4">
                      <div class="font-medium text-slate-900">${esc(role.name)}</div>
                      <div class="font-mono text-xs text-slate-500">${esc(role.slug)}${role.isSystem ? ' · System Role' : ''}</div>
                    </td>
                    <td class="px-4 py-4 text-slate-600 max-w-md">${esc(role.description)}</td>
                    <td class="px-4 py-4 text-right font-mono tabular-nums text-slate-900">${role.permissions.length} / ${ALL_PERMISSIONS.length}</td>
                    <td class="px-4 py-4 text-right font-mono tabular-nums text-slate-700">${role.usersCount}</td>
                    <td class="px-6 py-4 text-right whitespace-nowrap space-x-3">
                      ${
                        canEdit
                          ? `<button type="button" data-edit-role="${role.id}" class="text-xs font-medium text-blue-700 hover:underline">Edit Matrix</button>`
                          : `<span class="text-xs text-slate-400">View Only</span>`
                      }
                      ${
                        canDelete && !role.isSystem
                          ? `<button type="button" data-delete-role="${role.id}" class="text-xs font-medium text-red-700 hover:underline">Delete</button>`
                          : ''
                      }
                    </td>
                  </tr>
                `
                )
                .join('')}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  `;
}

function renderRoleFormView(): string {
  const existing = ui.editingRoleId ? appData.roles.find((r) => r.id === ui.editingRoleId) : undefined;
  const assigned = new Set(existing?.permissions ?? ['dashboard.view', 'jobs.view', 'applications.view']);
  const modules = Array.from(new Set(ALL_PERMISSIONS.map((p) => p.module)));

  return `
    <div class="max-w-4xl">
      <div class="mb-6 flex items-center justify-between">
        <div>
          <h1 class="font-display text-2xl font-bold text-slate-900">${existing ? `Edit Role: ${esc(existing.name)}` : 'Create Custom Role'}</h1>
          <p class="text-sm text-slate-500 mt-1">Assign exact module permissions for this role.</p>
        </div>
        <button type="button" data-nav="roles" class="text-xs font-medium text-slate-600 hover:text-slate-900">&larr; Back to Roles</button>
      </div>

      <form id="role-editor-form" class="bg-white border border-slate-200 rounded-lg p-6 space-y-6">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Role Name</label>
            <input type="text" name="name" value="${esc(existing?.name ?? '')}" required ${existing?.slug === 'super-admin' ? 'readonly' : ''} class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Description</label>
            <input type="text" name="description" value="${esc(existing?.description ?? '')}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
        </div>

        <div class="border-t border-slate-200 pt-5 space-y-4">
          <h2 class="font-display text-base font-semibold text-slate-900">Permission Matrix</h2>
          ${modules
            .map((mod) => {
              const perms = ALL_PERMISSIONS.filter((p) => p.module === mod);
              return `
                <div class="border border-slate-200 rounded-md p-4">
                  <div class="text-xs font-semibold text-slate-800 mb-3">${esc(mod)}</div>
                  <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    ${perms
                      .map(
                        (perm) => `
                      <label class="flex items-start gap-2.5 text-sm">
                        <input type="checkbox" name="permissions" value="${esc(perm.slug)}" ${assigned.has(perm.slug) ? 'checked' : ''} ${existing?.slug === 'super-admin' ? 'disabled' : ''} class="mt-0.5 rounded border-slate-300 text-blue-700" />
                        <span>
                          <span class="font-medium text-slate-800 block leading-tight">${esc(perm.name)}</span>
                          <span class="text-xs text-slate-500">${esc(perm.description)}</span>
                        </span>
                      </label>
                    `
                      )
                      .join('')}
                  </div>
                </div>
              `;
            })
            .join('')}
        </div>

        <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-200">
          <button type="button" data-nav="roles" class="px-4 py-2 text-sm text-slate-600">Cancel</button>
          <button type="submit" class="px-5 py-2 bg-blue-700 text-white text-sm font-medium rounded-md hover:bg-blue-800">Save Role</button>
        </div>
      </form>
    </div>
  `;
}

function renderSettingsView(): string {
  const {
    firebase,
    smtp,
    redis,
    companyName,
    companyTagline,
    companyEmail,
    companyPhone,
    companyWebsite,
    companyAddress,
    uiTheme,
    loginStyle,
    menuStyle,
  } = appData.settings;
  const superAdmin = isSuperAdmin();
  const canManage = hasPermission(appData, 'settings.manage');
  const theme = getActiveTheme();

  if (ui.settingsTab === 'appearance' && !superAdmin) {
    ui.settingsTab = 'firebase';
  }

  const tabBtn = (tab: UiState['settingsTab'], label: string): string => {
    const active = ui.settingsTab === tab;
    return `<button type="button" data-open-settings-tab="${tab}" class="px-4 py-2.5 text-sm font-medium border-b-2 -mb-px transition-colors whitespace-nowrap ${
      active ? 'border-slate-900 text-slate-900' : 'border-transparent text-slate-500 hover:text-slate-800'
    }">${esc(label)}</button>`;
  };

  let tabContent = '';
  if (ui.settingsTab === 'appearance' && superAdmin) {
    tabContent = `
      <form id="appearance-settings-form" class="bg-white border border-slate-200 rounded-lg p-6 space-y-7">
        <div class="flex items-start justify-between gap-4 border-b border-slate-200 pb-4">
          <div>
            <h2 class="font-display text-base font-semibold text-slate-900">Appearance &amp; Company Branding</h2>
            <p class="text-xs text-slate-500 mt-0.5">Super Admins can update the company name, color theme, menu layout, and login page style anytime.</p>
          </div>
          <button type="button" data-nav="login_preview" class="text-xs font-medium ${theme.accentText} hover:underline whitespace-nowrap shrink-0">Preview Login Page &rarr;</button>
        </div>

        <div class="space-y-4">
          <h3 class="font-display text-sm font-semibold text-slate-900">Company Information</h3>
          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
              <label class="block text-xs font-medium text-slate-700 mb-1">Company Name</label>
              <input type="text" name="companyName" value="${esc(companyName)}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
            </div>
            <div>
              <label class="block text-xs font-medium text-slate-700 mb-1">Company Tagline</label>
              <input type="text" name="companyTagline" value="${esc(companyTagline)}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
            </div>
            <div>
              <label class="block text-xs font-medium text-slate-700 mb-1">HR Contact Email</label>
              <input type="email" name="companyEmail" value="${esc(companyEmail)}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
            </div>
            <div>
              <label class="block text-xs font-medium text-slate-700 mb-1">Phone Number</label>
              <input type="text" name="companyPhone" value="${esc(companyPhone)}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
            </div>
            <div>
              <label class="block text-xs font-medium text-slate-700 mb-1">Company Website</label>
              <input type="url" name="companyWebsite" value="${esc(companyWebsite)}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
            </div>
            <div>
              <label class="block text-xs font-medium text-slate-700 mb-1">Office Address</label>
              <input type="text" name="companyAddress" value="${esc(companyAddress)}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
            </div>
          </div>
        </div>

        <div class="space-y-3">
          <h3 class="font-display text-sm font-semibold text-slate-900 border-b border-slate-200 pb-2">Color Theme (Instant Live Preview)</h3>
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
            ${Object.values(UI_THEMES)
              .map(
                (t) => `
              <button type="button" data-pick-theme="${t.key}" class="text-left border rounded-md p-3.5 transition-colors ${
                  uiTheme === t.key ? `${t.accentSoft} border-2` : 'border-slate-200 bg-white hover:border-slate-400'
                }">
                <div class="flex items-center gap-2 mb-1.5">
                  <span class="w-4 h-4 rounded-sm inline-block border border-black/15 shrink-0" style="background-color:${t.accentHex}"></span>
                  <span class="text-xs font-semibold text-slate-900">${esc(t.name)}</span>
                </div>
                <p class="text-[11px] text-slate-600 leading-relaxed">${esc(t.description)}</p>
              </button>
            `
              )
              .join('')}
          </div>
        </div>

        <div class="space-y-3">
          <h3 class="font-display text-sm font-semibold text-slate-900 border-b border-slate-200 pb-2">Menu / Navigation Style (Instant Live Preview)</h3>
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            ${Object.values(MENU_STYLES)
              .map(
                (m) => `
              <button type="button" data-pick-menu="${m.key}" class="text-left border rounded-md p-3 transition-colors ${
                  menuStyle === m.key ? `${theme.accentSoft} border-2` : 'border-slate-200 bg-white hover:border-slate-400'
                }">
                ${renderMenuWireframe(m.key, theme.accentHex)}
                <div class="text-xs font-semibold text-slate-900">${esc(m.name)}</div>
                <p class="text-[11px] text-slate-500 mt-0.5 leading-snug">${esc(m.description)}</p>
              </button>
            `
              )
              .join('')}
          </div>
        </div>

        <div class="space-y-3">
          <div class="flex items-center justify-between border-b border-slate-200 pb-2">
            <h3 class="font-display text-sm font-semibold text-slate-900">Login Page Style</h3>
            <button type="button" data-nav="login_preview" class="text-xs font-medium ${theme.accentText} hover:underline">Open Full Login Preview &rarr;</button>
          </div>
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            ${Object.values(LOGIN_STYLES)
              .map(
                (l) => `
              <button type="button" data-pick-login="${l.key}" class="text-left border rounded-md p-3 transition-colors ${
                  loginStyle === l.key ? `${theme.accentSoft} border-2` : 'border-slate-200 bg-white hover:border-slate-400'
                }">
                ${renderLoginWireframe(l.key, theme.accentHex)}
                <div class="text-xs font-semibold text-slate-900">${esc(l.name)}</div>
                <p class="text-[11px] text-slate-500 mt-0.5 leading-snug">${esc(l.description)}</p>
              </button>
            `
              )
              .join('')}
          </div>
        </div>

        <div class="flex items-center justify-between pt-4 border-t border-slate-200">
          <button type="button" data-action="reset-demo" class="text-xs text-slate-500 hover:text-red-700 hover:underline">Reset Preview Data</button>
          <button type="submit" class="px-5 py-2.5 ${theme.accentBg} text-white text-sm font-medium rounded-md">Save Appearance &amp; Company Profile</button>
        </div>
      </form>
    `;
  } else if (ui.settingsTab === 'workflow') {
    tabContent = `
      <form id="default-workflow-settings-form" class="bg-white border border-slate-200 rounded-lg p-6 space-y-5">
        <div class="border-b border-slate-200 pb-4">
          <h2 class="font-display text-base font-semibold text-slate-900">Default Application Workflow Management</h2>
          <p class="text-xs text-slate-500 mt-0.5">Define the organization-wide default recruitment workflow applied to all job postings that have <strong>Use Default Workflow</strong> enabled. Individual jobs can override this with a custom workflow.</p>
        </div>

        ${renderPreviewWorkflowBuilder('default', ui.settingsWorkflowDraft, canManage, 'Reset to System Default')}

        ${
          canManage
            ? `<div class="flex justify-end pt-3 border-t border-slate-200">
                <button type="submit" class="px-5 py-2 ${theme.accentBg} text-white text-sm font-medium rounded-md">Save Default Workflow</button>
              </div>`
            : ''
        }
      </form>
    `;
  } else if (ui.settingsTab === 'smtp') {
    tabContent = `
      <form id="settings-smtp-form" class="bg-white border border-slate-200 rounded-lg p-6 space-y-5">
        <div class="border-b border-slate-200 pb-4">
          <h2 class="font-display text-base font-semibold text-slate-900">SMTP Mail Settings</h2>
          <p class="text-xs text-slate-500 mt-0.5">Send a test email to verify your SMTP credentials before saving them to Laravel <code>.env</code>.</p>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
          <div class="md:col-span-2">
            <label class="block text-xs font-medium text-slate-700 mb-1">SMTP Host</label>
            <input type="text" name="host" value="${esc(smtp.host)}" ${!canManage ? 'readonly' : ''} data-settings-smtp-field required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Port</label>
            <input type="number" name="port" value="${smtp.port}" ${!canManage ? 'readonly' : ''} data-settings-smtp-field required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono" />
          </div>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">SMTP Username</label>
            <input type="text" name="username" value="${esc(smtp.username)}" ${!canManage ? 'readonly' : ''} data-settings-smtp-field required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">SMTP Password</label>
            <input type="password" name="password" placeholder="Leave blank to keep existing password" ${!canManage ? 'readonly' : ''} data-settings-smtp-field class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Encryption</label>
            <select name="encryption" ${!canManage ? 'disabled' : ''} data-settings-smtp-field class="w-full px-3 py-2 border border-slate-300 bg-white rounded-md text-sm">
              <option value="tls" ${smtp.encryption === 'tls' ? 'selected' : ''}>TLS (STARTTLS)</option>
              <option value="ssl" ${smtp.encryption === 'ssl' ? 'selected' : ''}>SSL (SMTPS)</option>
              <option value="none" ${smtp.encryption === 'none' ? 'selected' : ''}>None</option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">From Address</label>
            <input type="email" name="fromAddress" value="${esc(smtp.fromAddress)}" ${!canManage ? 'readonly' : ''} data-settings-smtp-field required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">From Name</label>
            <input type="text" name="fromName" value="${esc(smtp.fromName)}" ${!canManage ? 'readonly' : ''} data-settings-smtp-field required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
        </div>
        ${
          canManage
            ? `<div class="rounded-lg border border-slate-200 bg-slate-50 p-4 space-y-3">
                <div>
                  <h3 class="text-xs font-semibold text-slate-900">Verify SMTP With a Test Email</h3>
                  <p class="text-xs text-slate-500 mt-0.5">Enter an email address to send a test message. Saving is enabled once the test succeeds.</p>
                </div>
                <div class="flex flex-col sm:flex-row gap-2.5">
                  <input type="email" id="preview-settings-test-email" value="${esc(appData.settings.superAdmin.email)}" placeholder="you@company.com" class="flex-1 px-3 py-2 bg-white border border-slate-300 rounded-md text-sm" />
                  <button type="button" data-action="test-settings-smtp" class="px-4 py-2 bg-slate-900 hover:bg-slate-800 text-white text-xs font-medium rounded-md whitespace-nowrap">Send Test Email</button>
                </div>
                <div id="preview-settings-smtp-status" class="hidden rounded-md px-3 py-2 text-xs border"></div>
              </div>
              <div class="flex items-center justify-between gap-3 pt-2 border-t border-slate-200">
                <p id="preview-settings-smtp-hint" class="text-xs text-slate-500">Send a successful test email to unlock saving.</p>
                <button type="submit" id="preview-settings-smtp-save" ${ui.settingsSmtpTested ? '' : 'disabled'} class="px-5 py-2 ${theme.accentBg} text-white text-sm font-medium rounded-md disabled:opacity-45 disabled:cursor-not-allowed">Save SMTP Credentials</button>
              </div>`
            : ''
        }
      </form>
    `;
  } else if (ui.settingsTab === 'redis') {
    tabContent = `
      <form id="redis-settings-form" class="bg-white border border-slate-200 rounded-lg p-6 space-y-5">
        <div class="border-b border-slate-200 pb-4">
          <h2 class="font-display text-base font-semibold text-slate-900">Optional Redis Cache &amp; Session Driver</h2>
          <p class="text-xs text-slate-500 mt-0.5">Can be enabled or disabled anytime; reverts cleanly to MySQL database sessions.</p>
        </div>
        <label class="flex items-center gap-2.5 text-sm text-slate-800">
          <input type="checkbox" name="redisEnabled" ${redis.enabled ? 'checked' : ''} ${!canManage ? 'disabled' : ''} class="rounded border-slate-300" />
          Enable Redis (${esc(redis.host)}:${redis.port})
        </label>
        ${
          canManage
            ? `<div class="flex justify-end pt-2"><button type="submit" class="px-5 py-2 bg-slate-900 text-white text-sm font-medium rounded-md hover:bg-slate-800">Save Redis Settings</button></div>`
            : ''
        }
      </form>
    `;
  } else {
    tabContent = `
      <form id="firebase-settings-form" class="bg-white border border-slate-200 rounded-lg p-6 space-y-4">
        <div class="flex items-start justify-between gap-4 border-b border-slate-200 pb-4">
          <div>
            <h2 class="font-display text-base font-semibold text-slate-900">Firebase Mobile OTP Credentials</h2>
            <p class="text-xs text-slate-500 mt-0.5">Stored in MySQL <code>settings</code> table and injected into the candidate application form for SMS OTP validation.</p>
          </div>
          <label class="flex items-center gap-2 text-xs font-medium text-slate-700 whitespace-nowrap">
            <input type="checkbox" name="otpEnabled" ${firebase.otpEnabled ? 'checked' : ''} ${!canManage ? 'disabled' : ''} class="rounded border-slate-300" />
            Require Mobile OTP
          </label>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Firebase API Key</label>
            <input type="text" name="apiKey" value="${esc(firebase.apiKey)}" ${!canManage ? 'readonly' : ''} class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Auth Domain</label>
            <input type="text" name="authDomain" value="${esc(firebase.authDomain)}" ${!canManage ? 'readonly' : ''} class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Project ID</label>
            <input type="text" name="projectId" value="${esc(firebase.projectId)}" ${!canManage ? 'readonly' : ''} class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Storage Bucket</label>
            <input type="text" name="storageBucket" value="${esc(firebase.storageBucket)}" ${!canManage ? 'readonly' : ''} class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Messaging Sender ID</label>
            <input type="text" name="messagingSenderId" value="${esc(firebase.messagingSenderId)}" ${!canManage ? 'readonly' : ''} class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">App ID</label>
            <input type="text" name="appId" value="${esc(firebase.appId)}" ${!canManage ? 'readonly' : ''} class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono" />
          </div>
        </div>

        ${
          canManage
            ? `<div class="flex justify-end pt-2"><button type="submit" class="px-5 py-2 ${theme.accentBg} text-white text-sm font-medium rounded-md">Save Firebase OTP Settings</button></div>`
            : ''
        }
      </form>
    `;
  }

  return `
    <div class="max-w-4xl space-y-6">
      <div>
        <h1 class="font-display text-2xl font-bold tracking-tight text-slate-900">System Settings</h1>
        <p class="text-sm text-slate-500 mt-1">Manage appearance, company branding, Firebase Mobile OTP, SMTP mail, and optional Redis for ${esc(getCompanyName())}.</p>
      </div>

      ${!canManage ? `<div class="px-4 py-3 border border-amber-200 bg-amber-50 text-amber-800 text-xs rounded-md">Read-only mode: current RBAC role (${esc(getActiveRole(appData).name)}) cannot modify system settings. Appearance settings are restricted to Super Admin.</div>` : ''}

      <div class="flex flex-wrap items-center gap-1 border-b border-slate-200">
        ${superAdmin ? tabBtn('appearance', 'Appearance') : ''}
        ${tabBtn('workflow', 'Application Workflow')}
        ${tabBtn('firebase', 'Firebase OTP')}
        ${tabBtn('smtp', 'SMTP Mail')}
        ${tabBtn('redis', 'Redis')}
      </div>

      ${tabContent}
    </div>
  `;
}

function renderMenuWireframe(key: MenuStyleKey, accentHex: string): string {
  if (key === 'sidebar-dark') {
    return `<div class="h-12 border border-slate-200 rounded flex overflow-hidden bg-slate-50 mb-2">
      <div class="w-8 bg-slate-900 p-1.5 space-y-1"><div class="h-1.5 rounded bg-white/80"></div><div class="h-1 rounded bg-white/30"></div><div class="h-1 rounded bg-white/30"></div></div>
      <div class="flex-1 p-1.5 space-y-1"><div class="h-2 bg-white border border-slate-200 rounded"></div><div class="h-5 bg-white border border-slate-200 rounded"></div></div>
    </div>`;
  }
  if (key === 'sidebar-compact') {
    return `<div class="h-12 border border-slate-200 rounded flex overflow-hidden bg-slate-50 mb-2">
      <div class="w-4 bg-white border-r border-slate-200 p-1 space-y-1"><div class="h-1.5 rounded" style="background:${accentHex}"></div><div class="h-1 rounded bg-slate-300"></div><div class="h-1 rounded bg-slate-300"></div></div>
      <div class="flex-1 p-1.5 space-y-1"><div class="h-2 bg-white border border-slate-200 rounded"></div><div class="h-5 bg-white border border-slate-200 rounded"></div></div>
    </div>`;
  }
  if (key === 'top-horizontal') {
    return `<div class="h-12 border border-slate-200 rounded flex flex-col overflow-hidden bg-slate-50 mb-2">
      <div class="h-3.5 bg-slate-900 px-2 flex items-center gap-1.5"><div class="w-4 h-1 rounded bg-white"></div><div class="w-3 h-1 rounded bg-white/40"></div><div class="w-3 h-1 rounded bg-white/40"></div></div>
      <div class="flex-1 p-1.5"><div class="h-full bg-white border border-slate-200 rounded"></div></div>
    </div>`;
  }
  return `<div class="h-12 border border-slate-200 rounded flex overflow-hidden bg-slate-50 mb-2">
    <div class="w-8 bg-white border-r border-slate-200 p-1.5 space-y-1"><div class="h-1.5 rounded" style="background:${accentHex}"></div><div class="h-1 rounded bg-slate-200"></div><div class="h-1 rounded bg-slate-200"></div></div>
    <div class="flex-1 p-1.5 space-y-1"><div class="h-2 bg-white border border-slate-200 rounded"></div><div class="h-5 bg-white border border-slate-200 rounded"></div></div>
  </div>`;
}

function renderLoginWireframe(key: LoginStyleKey, accentHex: string): string {
  if (key === 'split-brand') {
    return `<div class="h-12 border border-slate-200 rounded grid grid-cols-2 overflow-hidden mb-2">
      <div class="bg-slate-900 p-2 flex flex-col justify-between"><div class="w-8 h-1 rounded bg-white/80"></div><div class="w-12 h-1 rounded bg-white/35"></div></div>
      <div class="bg-white p-2 flex flex-col justify-center gap-1"><div class="h-1.5 bg-slate-200 rounded"></div><div class="h-1.5 rounded" style="background:${accentHex}"></div></div>
    </div>`;
  }
  if (key === 'editorial-sidebar') {
    return `<div class="h-12 border border-slate-200 rounded grid grid-cols-5 overflow-hidden mb-2">
      <div class="col-span-2 bg-white border-r border-slate-200 p-1.5 flex flex-col justify-center gap-1"><div class="h-1.5 bg-slate-200 rounded"></div><div class="h-1.5 rounded" style="background:${accentHex}"></div></div>
      <div class="col-span-3 bg-slate-900 p-2 flex items-end"><div class="w-10 h-1 rounded bg-white/60"></div></div>
    </div>`;
  }
  if (key === 'elevated-banner') {
    return `<div class="h-12 border border-slate-200 rounded flex flex-col overflow-hidden bg-slate-50 mb-2">
      <div class="h-5 bg-slate-900"></div>
      <div class="-mt-2.5 mx-auto w-14 h-7 bg-white border border-slate-200 rounded p-1 space-y-1"><div class="h-1 bg-slate-200 rounded"></div><div class="h-1.5 rounded" style="background:${accentHex}"></div></div>
    </div>`;
  }
  return `<div class="h-12 border border-slate-200 rounded bg-slate-100 flex items-center justify-center mb-2">
    <div class="w-14 h-8 bg-white border border-slate-200 rounded p-1.5 space-y-1"><div class="h-1 bg-slate-200 rounded"></div><div class="h-1.5 rounded" style="background:${accentHex}"></div></div>
  </div>`;
}

function renderInstallerView(): string {
  const step = ui.installerStep;
  const theme = getActiveTheme();
  const steps = [
    { num: 1, label: 'Prerequisites' },
    { num: 2, label: 'MySQL Database' },
    { num: 3, label: 'Redis (Optional)' },
    { num: 4, label: 'SMTP Mail' },
    { num: 5, label: 'Super Admin' },
    { num: 6, label: 'Theme & Company' },
  ];

  const {
    db,
    redis,
    smtp,
    superAdmin,
    companyName,
    companyTagline,
    companyEmail,
    companyPhone,
    companyWebsite,
    companyAddress,
    uiTheme,
    loginStyle,
    menuStyle,
  } = appData.settings;

  let body = '';
  if (step === 1) {
    const checks = [
      { label: 'PHP Version >= 8.2.0', detail: '8.3.12' },
      { label: 'PDO & pdo_mysql + OpenSSL, Mbstring, BCMath, XML, Fileinfo', detail: 'Loaded' },
      { label: 'Auto-created .env, APP_KEY & connected APP_URL (Zero-CLI)', detail: 'Auto-Generated' },
      { label: 'Laravel Framework Dependencies (In-Browser Bootstrap)', detail: 'Installed' },
      { label: 'Writable storage/ & bootstrap/cache/ directories', detail: '0775 Writable' },
    ];
    body = `
      <h2 class="font-display text-lg font-semibold text-slate-900">Step 1: Checking Server Pre-requisites</h2>
      <p class="text-sm text-slate-500 mt-1 mb-5">Verifies PHP 8.2+, MySQL PDO extensions, and directory permissions via <code>InstallController::step1</code>.</p>
      <div class="border border-slate-200 rounded-md divide-y divide-slate-200 mb-6">
        ${checks
          .map(
            (c) => `
          <div class="px-4 py-3 flex items-center justify-between text-sm">
            <span class="text-slate-700">${esc(c.label)}</span>
            <span class="font-mono text-xs text-emerald-700">${esc(c.detail)} · Passed</span>
          </div>
        `
          )
          .join('')}
      </div>
      <div class="flex justify-end">
        <button type="button" data-installer-goto="2" class="px-5 py-2.5 ${theme.accentBg} text-white text-sm font-medium rounded-md">Continue to MySQL Setup</button>
      </div>
    `;
  } else if (step === 2) {
    body = `
      <h2 class="font-display text-lg font-semibold text-slate-900">Step 2: Connect MySQL Database</h2>
      <p class="text-sm text-slate-500 mt-1 mb-5">Tests live PDO MySQL connection, writes <code>.env</code>, executes migrations, and seeds default RBAC roles.</p>
      <form id="installer-step2-form" class="space-y-4">
        <div class="grid grid-cols-3 gap-4">
          <div class="col-span-2">
            <label class="block text-xs font-medium text-slate-700 mb-1">MySQL Host</label>
            <input type="text" name="host" value="${esc(db.host)}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Port</label>
            <input type="number" name="port" value="${db.port}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono" />
          </div>
        </div>
        <div>
          <label class="block text-xs font-medium text-slate-700 mb-1">Database Name</label>
          <input type="text" name="database" value="${esc(db.database)}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
        </div>
        <div class="grid grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Username</label>
            <input type="text" name="username" value="${esc(db.username)}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Password</label>
            <input type="password" name="password" placeholder="••••••••" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
        </div>
        <div class="flex items-center justify-between pt-4 border-t border-slate-200">
          <button type="button" data-installer-goto="1" class="text-sm text-slate-600 hover:text-slate-900">Back</button>
          <button type="submit" class="px-5 py-2.5 ${theme.accentBg} text-white text-sm font-medium rounded-md">Test MySQL &amp; Run Migrations</button>
        </div>
      </form>
    `;
  } else if (step === 3) {
    body = `
      <h2 class="font-display text-lg font-semibold text-slate-900">Step 3: Connect Redis (Optional)</h2>
      <p class="text-sm text-slate-500 mt-1 mb-5">Connect Redis via Predis for fast sessions and cache, or skip to continue using MySQL database drivers.</p>
      <form id="installer-step3-form" class="space-y-4">
        <div class="grid grid-cols-3 gap-4">
          <div class="col-span-2">
            <label class="block text-xs font-medium text-slate-700 mb-1">Redis Host</label>
            <input type="text" name="host" value="${esc(redis.host)}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Port</label>
            <input type="number" name="port" value="${redis.port}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono" />
          </div>
        </div>
        <div>
          <label class="block text-xs font-medium text-slate-700 mb-1">Redis Password (optional)</label>
          <input type="password" name="password" placeholder="Leave blank if none" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
        </div>
        <div class="flex items-center justify-between pt-4 border-t border-slate-200">
          <button type="button" data-installer-goto="2" class="text-sm text-slate-600 hover:text-slate-900">Back</button>
          <div class="flex items-center gap-3">
            <button type="button" data-action="skip-redis" class="px-4 py-2.5 border border-slate-300 text-slate-700 text-sm font-medium rounded-md hover:bg-slate-50">Skip Redis</button>
            <button type="submit" class="px-5 py-2.5 ${theme.accentBg} text-white text-sm font-medium rounded-md">Connect Redis</button>
          </div>
        </div>
      </form>
    `;
  } else if (step === 4) {
    body = `
      <h2 class="font-display text-lg font-semibold text-slate-900">Step 4: SMTP Mail Credentials</h2>
      <p class="text-sm text-slate-500 mt-1 mb-5">Configure outbound SMTP and send a test email before saving credentials.</p>
      <form id="installer-step4-form" class="space-y-4">
        <div class="grid grid-cols-3 gap-4">
          <div class="col-span-2">
            <label class="block text-xs font-medium text-slate-700 mb-1">SMTP Host</label>
            <input type="text" name="host" value="${esc(smtp.host)}" data-install-smtp-field required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Port</label>
            <input type="number" name="port" value="${smtp.port}" data-install-smtp-field required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono" />
          </div>
        </div>
        <div class="grid grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">SMTP Username</label>
            <input type="text" name="username" value="${esc(smtp.username)}" data-install-smtp-field required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">SMTP Password</label>
            <input type="password" name="password" value="••••••••" data-install-smtp-field required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
        </div>
        <div class="grid grid-cols-3 gap-4">
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Encryption</label>
            <select name="encryption" data-install-smtp-field class="w-full px-3 py-2 border border-slate-300 bg-white rounded-md text-sm">
              <option value="tls" ${smtp.encryption === 'tls' ? 'selected' : ''}>TLS (STARTTLS)</option>
              <option value="ssl" ${smtp.encryption === 'ssl' ? 'selected' : ''}>SSL (SMTPS)</option>
              <option value="none" ${smtp.encryption === 'none' ? 'selected' : ''}>None</option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">From Address</label>
            <input type="email" name="fromAddress" value="${esc(smtp.fromAddress)}" data-install-smtp-field required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">From Name</label>
            <input type="text" name="fromName" value="${esc(smtp.fromName)}" data-install-smtp-field required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
        </div>
        <div class="rounded-lg border border-slate-200 bg-slate-50 p-4 space-y-3">
          <div>
            <h3 class="text-xs font-semibold text-slate-900">Verify SMTP With a Test Email</h3>
            <p class="text-xs text-slate-500 mt-0.5">Enter an email address to send a test message. You can save and continue once the test succeeds.</p>
          </div>
          <div class="flex flex-col sm:flex-row gap-2.5">
            <input type="email" id="preview-install-test-email" value="${esc(appData.settings.superAdmin.email)}" placeholder="you@company.com" class="flex-1 px-3 py-2 bg-white border border-slate-300 rounded-md text-sm" />
            <button type="button" data-action="test-install-smtp" class="px-4 py-2 bg-slate-900 hover:bg-slate-800 text-white text-xs font-medium rounded-md whitespace-nowrap">Send Test Email</button>
          </div>
          <div id="preview-install-smtp-status" class="hidden rounded-md px-3 py-2 text-xs border"></div>
        </div>
        <div class="flex items-center justify-between pt-4 border-t border-slate-200">
          <button type="button" data-installer-goto="3" class="text-sm text-slate-600 hover:text-slate-900">Back</button>
          <button type="submit" id="preview-install-smtp-save" ${ui.installSmtpTested ? '' : 'disabled'} class="px-5 py-2.5 ${theme.accentBg} text-white text-sm font-medium rounded-md disabled:opacity-45 disabled:cursor-not-allowed">Save SMTP &amp; Continue</button>
        </div>
      </form>
    `;
  } else if (step === 5) {
    body = `
      <h2 class="font-display text-lg font-semibold text-slate-900">Step 5: Create Super Admin Account</h2>
      <p class="text-sm text-slate-500 mt-1 mb-5">Creates the primary Super Admin account in MySQL. Company information and themes are configured next in Step 6.</p>
      <form id="installer-step5-form" class="space-y-4">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Super Admin Full Name</label>
            <input type="text" name="name" value="${esc(superAdmin.name)}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Work Email</label>
            <input type="email" name="email" value="${esc(superAdmin.email)}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Password (min 8 chars)</label>
            <input type="password" name="password" value="Meridian2026!" minlength="8" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Confirm Password</label>
            <input type="password" name="passwordConfirm" value="Meridian2026!" minlength="8" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
        </div>
        <div class="flex items-center justify-between pt-4 border-t border-slate-200">
          <button type="button" data-installer-goto="4" class="text-sm text-slate-600 hover:text-slate-900">Back</button>
          <button type="submit" class="px-5 py-2.5 ${theme.accentBg} text-white text-sm font-medium rounded-md">Create Super Admin &amp; Continue</button>
        </div>
      </form>
    `;
  } else {
    body = `
      <h2 class="font-display text-lg font-semibold text-slate-900">Step 6: Theme, Login Page Style, Menu Style &amp; Company Information</h2>
      <p class="text-sm text-slate-500 mt-1 mb-6">Click any theme, menu style, or login style to preview it live. Finishing locks <code>/install</code> and opens your HR Dashboard.</p>

      <form id="installer-step6-form" class="space-y-7">
        <div class="space-y-4">
          <h3 class="font-display text-sm font-semibold text-slate-900 border-b border-slate-200 pb-2">1. Company Information</h3>
          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
              <label class="block text-xs font-medium text-slate-700 mb-1">Company Name</label>
              <input type="text" name="companyName" value="${esc(companyName)}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
            </div>
            <div>
              <label class="block text-xs font-medium text-slate-700 mb-1">Company Tagline</label>
              <input type="text" name="companyTagline" value="${esc(companyTagline)}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
            </div>
            <div>
              <label class="block text-xs font-medium text-slate-700 mb-1">HR Contact Email</label>
              <input type="email" name="companyEmail" value="${esc(companyEmail)}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
            </div>
            <div>
              <label class="block text-xs font-medium text-slate-700 mb-1">Phone Number</label>
              <input type="text" name="companyPhone" value="${esc(companyPhone)}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
            </div>
            <div>
              <label class="block text-xs font-medium text-slate-700 mb-1">Website URL</label>
              <input type="url" name="companyWebsite" value="${esc(companyWebsite)}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
            </div>
            <div>
              <label class="block text-xs font-medium text-slate-700 mb-1">Office Address</label>
              <input type="text" name="companyAddress" value="${esc(companyAddress)}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
            </div>
          </div>
        </div>

        <div class="space-y-3">
          <h3 class="font-display text-sm font-semibold text-slate-900 border-b border-slate-200 pb-2">2. Choose Color Theme (Live Preview)</h3>
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
            ${Object.values(UI_THEMES)
              .map(
                (t) => `
              <button type="button" data-pick-theme="${t.key}" class="text-left border rounded-md p-3.5 transition-colors ${
                  uiTheme === t.key ? `${t.accentSoft} border-2` : 'border-slate-200 bg-white hover:border-slate-400'
                }">
                <div class="flex items-center gap-2 mb-1.5">
                  <span class="w-4 h-4 rounded-sm inline-block border border-black/15 shrink-0" style="background-color:${t.accentHex}"></span>
                  <span class="text-xs font-semibold text-slate-900">${esc(t.name)}</span>
                </div>
                <p class="text-[11px] text-slate-600 leading-relaxed">${esc(t.description)}</p>
              </button>
            `
              )
              .join('')}
          </div>
        </div>

        <div class="space-y-3">
          <h3 class="font-display text-sm font-semibold text-slate-900 border-b border-slate-200 pb-2">3. Choose Menu / Navigation Style (Live Preview)</h3>
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            ${Object.values(MENU_STYLES)
              .map(
                (m) => `
              <button type="button" data-pick-menu="${m.key}" class="text-left border rounded-md p-3 transition-colors ${
                  menuStyle === m.key ? `${theme.accentSoft} border-2` : 'border-slate-200 bg-white hover:border-slate-400'
                }">
                ${renderMenuWireframe(m.key, theme.accentHex)}
                <div class="text-xs font-semibold text-slate-900">${esc(m.name)}</div>
                <p class="text-[11px] text-slate-500 mt-0.5 leading-snug">${esc(m.description)}</p>
              </button>
            `
              )
              .join('')}
          </div>
        </div>

        <div class="space-y-3">
          <div class="flex items-center justify-between border-b border-slate-200 pb-2">
            <h3 class="font-display text-sm font-semibold text-slate-900">4. Choose Login Page Style</h3>
            <button type="button" data-nav="login_preview" class="text-xs font-medium ${theme.accentText} hover:underline">Open Full Login Preview &rarr;</button>
          </div>
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
            ${Object.values(LOGIN_STYLES)
              .map(
                (l) => `
              <button type="button" data-pick-login="${l.key}" class="text-left border rounded-md p-3 transition-colors ${
                  loginStyle === l.key ? `${theme.accentSoft} border-2` : 'border-slate-200 bg-white hover:border-slate-400'
                }">
                ${renderLoginWireframe(l.key, theme.accentHex)}
                <div class="text-xs font-semibold text-slate-900">${esc(l.name)}</div>
                <p class="text-[11px] text-slate-500 mt-0.5 leading-snug">${esc(l.description)}</p>
              </button>
            `
              )
              .join('')}
          </div>
        </div>

        <div class="flex items-center justify-between pt-4 border-t border-slate-200">
          <button type="button" data-installer-goto="5" class="text-sm text-slate-600 hover:text-slate-900">Back</button>
          <button type="submit" class="px-5 py-2.5 ${theme.accentBg} text-white text-sm font-medium rounded-md">Finish Installation &amp; Open Dashboard</button>
        </div>
      </form>
    `;
  }

  return `
    <div class="max-w-4xl space-y-6">
      <div>
        <h1 class="font-display text-2xl font-bold tracking-tight text-slate-900">6-Step Laravel Installation Setup</h1>
        <p class="text-sm text-slate-500 mt-1">Interactive walkthrough of <code>/install</code> backed by <code>InstallController.php</code> and Blade templates.</p>
      </div>

      <ol class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-6 gap-2">
        ${steps
          .map(
            (s) => `
          <li>
            <button type="button" data-installer-goto="${s.num}" class="w-full text-left border rounded-md px-3 py-2.5 text-xs transition-colors ${
              s.num === step
                ? `${theme.accentSoft} font-semibold`
                : s.num < step
                  ? 'border-emerald-200 bg-emerald-50 text-emerald-800'
                  : 'border-slate-200 bg-slate-100/70 text-slate-500 hover:bg-white'
            }">
              <div class="font-mono text-[11px]">Step ${s.num}</div>
              <div class="truncate mt-0.5">${esc(s.label)}</div>
            </button>
          </li>
        `
          )
          .join('')}
      </ol>

      <div class="bg-white border border-slate-200 rounded-lg p-7">
        ${body}
      </div>
    </div>
  `;
}

function renderLoginPreviewView(): string {
  const theme = getActiveTheme();
  const { loginStyle, companyName, companyTagline, companyEmail, companyAddress } = appData.settings;

  const formHtml = `
    <form class="space-y-4" onsubmit="event.preventDefault()">
      <div>
        <label class="block text-xs font-medium text-slate-700 mb-1">Work Email</label>
        <input type="email" value="${esc(appData.settings.superAdmin.email)}" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
      </div>
      <div>
        <label class="block text-xs font-medium text-slate-700 mb-1">Password</label>
        <input type="password" value="••••••••••••" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
      </div>
      <button type="button" data-nav="dashboard" class="w-full py-2.5 px-4 ${theme.accentBg} text-white text-sm font-medium rounded-md">
        Sign In to HR Workspace
      </button>
      <div class="pt-3 border-t border-slate-200 text-center">
        <button type="button" data-nav="careers" class="text-xs ${theme.accentText} hover:underline">Return to Public Careers Portal</button>
      </div>
    </form>
  `;

  let previewFrame = '';
  if (loginStyle === 'split-brand') {
    previewFrame = `
      <div class="grid grid-cols-1 lg:grid-cols-2 min-h-[480px] border border-slate-200 rounded-lg overflow-hidden bg-white">
        <div class="${theme.panelDark} text-white p-10 flex flex-col justify-between">
          <div>
            <div class="font-display text-xl font-bold">${esc(companyName)}</div>
            <p class="text-white/75 text-xs mt-1.5 max-w-sm">${esc(companyTagline)}</p>
          </div>
          <div class="space-y-2 max-w-sm">
            <h2 class="font-display text-2xl font-bold leading-snug">Unified HR Operations &amp; Candidate Workflow</h2>
            <p class="text-xs text-white/70">Role-based access, active job pipelines, and OTP-verified candidate tracking.</p>
          </div>
          <div class="text-xs text-white/60">${esc(companyAddress || companyEmail)}</div>
        </div>
        <div class="p-10 flex items-center justify-center bg-white">
          <div class="w-full max-w-sm">
            <h3 class="font-display text-xl font-bold text-slate-900">Staff Sign In</h3>
            <p class="text-xs text-slate-500 mt-1 mb-6">Enter your work credentials to continue.</p>
            ${formHtml}
          </div>
        </div>
      </div>
    `;
  } else if (loginStyle === 'editorial-sidebar') {
    previewFrame = `
      <div class="grid grid-cols-1 lg:grid-cols-12 min-h-[480px] border border-slate-200 rounded-lg overflow-hidden bg-white">
        <div class="lg:col-span-5 bg-white border-r border-slate-200 p-8 flex flex-col justify-between">
          <div class="font-display text-base font-bold text-slate-900">${esc(companyName)}</div>
          <div class="py-6">
            <h3 class="font-display text-xl font-bold text-slate-900">Welcome back</h3>
            <p class="text-xs text-slate-500 mt-1 mb-5">Sign in to manage hiring workflows and team roles.</p>
            ${formHtml}
          </div>
          <div class="text-xs text-slate-400">${esc(companyEmail)}</div>
        </div>
        <div class="lg:col-span-7 ${theme.panelDark} text-white p-12 flex items-end">
          <div class="max-w-md">
            <div class="text-xs text-white/70 mb-2">Human Resource Management Suite</div>
            <h2 class="font-display text-2xl font-bold leading-snug">${esc(companyTagline)}</h2>
          </div>
        </div>
      </div>
    `;
  } else if (loginStyle === 'elevated-banner') {
    previewFrame = `
      <div class="min-h-[480px] border border-slate-200 rounded-lg overflow-hidden ${theme.canvasBg} flex flex-col">
        <div class="${theme.panelDark} text-white pt-10 pb-24 px-6 text-center">
          <div class="font-display text-2xl font-bold">${esc(companyName)}</div>
          <p class="text-xs text-white/75 mt-1">${esc(companyTagline)}</p>
        </div>
        <div class="-mt-16 px-6 pb-10 flex justify-center">
          <div class="w-full max-w-md bg-white border border-slate-200 rounded-lg p-7 shadow-xs">
            <h3 class="font-display text-lg font-bold text-slate-900">Sign in to HR Workspace</h3>
            <p class="text-xs text-slate-500 mt-1 mb-5">Authorized staff access only.</p>
            ${formHtml}
          </div>
        </div>
      </div>
    `;
  } else {
    previewFrame = `
      <div class="min-h-[480px] border border-slate-200 rounded-lg ${theme.canvasBg} flex items-center justify-center p-8">
        <div class="w-full max-w-md bg-white border border-slate-200 rounded-lg p-8">
          <div class="font-display text-base font-bold ${theme.accentText}">${esc(companyName)}</div>
          <h3 class="font-display text-xl font-bold text-slate-900 mt-1.5">Sign in to your account</h3>
          <p class="text-xs text-slate-500 mt-1 mb-6">${esc(companyTagline)}</p>
          ${formHtml}
        </div>
      </div>
    `;
  }

  return `
    <div class="space-y-5">
      <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
          <h1 class="font-display text-2xl font-bold tracking-tight text-slate-900">Login Page Style Preview</h1>
          <p class="text-sm text-slate-500 mt-1">Live preview of <code>resources/views/auth/login.blade.php</code> styled with your selected theme and company details.</p>
        </div>
        <div class="flex flex-wrap items-center gap-1 p-1 bg-slate-200/70 rounded-md">
          ${Object.values(LOGIN_STYLES)
            .map(
              (l) => `
            <button type="button" data-pick-login="${l.key}" class="px-3 py-1.5 text-xs font-medium rounded whitespace-nowrap transition-colors ${
                loginStyle === l.key ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600 hover:text-slate-900'
              }">${esc(l.name)}</button>
          `
            )
            .join('')}
        </div>
      </div>

      ${
        ui.isLoggedIn
          ? `<div class="px-4 py-3 border border-blue-200 bg-blue-50 text-blue-900 text-xs rounded-md flex flex-wrap items-center justify-between gap-3">
              <span><strong>Auth Redirect Active:</strong> Logged-in users visiting <code>/login</code> in Laravel are automatically redirected to <code>/admin/dashboard</code>. Previewing style below for Super Admin customization.</span>
              <button type="button" data-action="toggle-auth" class="px-2.5 py-1 bg-white border border-blue-300 text-blue-800 rounded font-medium hover:bg-blue-100 whitespace-nowrap">Preview as Guest</button>
            </div>`
          : ''
      }

      ${previewFrame}
    </div>
  `;
}

function renderPublicPortalBar(): string {
  const brand = getCompanyName();
  const theme = getActiveTheme();
  return `
    <div class="bg-white border border-slate-200 rounded-lg px-6 h-16 flex items-center justify-between gap-6">
      <button type="button" data-nav="careers" class="font-display text-base font-bold text-slate-900 whitespace-nowrap shrink-0">
        ${esc(brand)}
      </button>
      <div class="flex items-center gap-6 text-xs font-medium text-slate-600">
        <button type="button" data-nav="careers" class="hover:text-slate-900 whitespace-nowrap ${ui.view === 'careers' ? 'text-slate-900 font-semibold' : ''}">Open Positions</button>
        <button type="button" data-nav="careers_track" class="hover:text-slate-900 whitespace-nowrap ${ui.view === 'careers_track' ? 'text-slate-900 font-semibold' : ''}">Track Application</button>
      </div>
      ${
        ui.isLoggedIn
          ? `<button type="button" data-nav="dashboard" class="px-4 py-2 text-xs font-medium ${theme.accentBg} text-white rounded-md whitespace-nowrap shrink-0">Dashboard</button>`
          : `<button type="button" data-nav="login_preview" class="px-4 py-2 text-xs font-medium bg-slate-900 text-white rounded-md hover:bg-slate-800 whitespace-nowrap shrink-0">Login</button>`
      }
    </div>
  `;
}

function renderCareersView(): string {
  const activeJobs = appData.jobs.filter((j) => j.status === 'active');
  const theme = getActiveTheme();
  const brand = getCompanyName();
  return `
    <div class="space-y-6">
      ${renderPublicPortalBar()}

      <div class="pb-6 border-b border-slate-200 flex flex-wrap items-end justify-between gap-4">
        <div class="max-w-2xl">
          <h1 class="font-display text-2xl font-bold tracking-tight text-slate-900 text-balance">Open Positions at ${esc(brand)}</h1>
          <p class="text-sm text-slate-600 mt-1">Only jobs marked <strong>Active</strong> in the HR Jobs Module are visible here. Applicants verify their mobile number with OTP before submission.</p>
        </div>
        <button type="button" data-nav="careers_track" class="px-4 py-2 border border-slate-300 bg-white text-slate-800 text-xs font-medium rounded-md hover:bg-slate-50 whitespace-nowrap">
          Track Existing Application
        </button>
      </div>

      <div class="bg-white border border-slate-200 rounded-lg divide-y divide-slate-200">
        ${
          activeJobs.length === 0
            ? `<div class="p-10 text-center text-sm text-slate-500">No active job openings at this time. Activate a job from the Jobs Module to publish it here.</div>`
            : activeJobs
                .map(
                  (job) => `
              <div class="p-6 flex flex-col md:flex-row md:items-center justify-between gap-4 hover:bg-slate-50/70 transition-colors">
                <div>
                  <h2 class="font-display text-lg font-semibold text-slate-900">${esc(job.title)}</h2>
                  <div class="text-xs text-slate-500 mt-1 flex flex-wrap items-center gap-2">
                    <span>${esc(job.department)}</span>
                    <span>·</span>
                    <span>${esc(job.location)}</span>
                    <span>·</span>
                    <span>${esc(employmentLabel(job.employmentType))}</span>
                    <span>·</span>
                    <span>${esc(workModeLabel(job.workMode))}</span>
                    ${job.salaryRange ? `<span>·</span><span class="font-mono text-slate-700">${esc(job.salaryRange)}</span>` : ''}
                  </div>
                  <p class="text-sm text-slate-600 mt-2 max-w-2xl">${esc(job.summary)}</p>
                </div>
                <button type="button" data-apply-job="${job.id}" class="px-5 py-2.5 ${theme.accentBg} text-white text-sm font-medium rounded-md whitespace-nowrap shrink-0">
                  Apply Now
                </button>
              </div>
            `
                )
                .join('')
        }
      </div>

      <div class="text-center text-xs text-slate-500 pt-2">
        &copy; 2026 ${esc(brand)}. All rights reserved.
      </div>
    </div>
  `;
}

function renderCareersApplyView(): string {
  const job = ui.selectedJobIdForApply ? getJobById(ui.selectedJobIdForApply) : appData.jobs.find((j) => j.status === 'active');
  if (!job) {
    ui.view = 'careers';
    return renderCareersView();
  }
  const selectedAppForm = resolveJobApplicationForm(appData, job);
  const fields: FormFieldDef[] = selectedAppForm?.fields ?? [];
  const prefills = selectedAppForm
    ? resolveFormQueryPrefill(selectedAppForm, ui.previewQueryString, {
        job_title: job.title,
        department: job.department,
      })
    : {};

  const mobileField =
    fields.find((f) => !f.hidden && (f.key === 'mobile_number' || f.key === 'phone' || f.type === 'phone')) ?? null;
  const mobileFieldKey = mobileField?.key ?? null;
  const otpRequired = Boolean(
    mobileFieldKey &&
      appData.settings.firebase.otpEnabled &&
      (selectedAppForm?.submissionSettings.requireMobileOtp ?? true)
  );

  // Sync country code + local mobile from query prefill if user has not typed in OTP mobile yet
  let activeCountryCode = ui.otpCountryCode;
  let activeLocalMobile = ui.otpMobile;
  if (mobileFieldKey && !activeLocalMobile && prefills[mobileFieldKey]) {
    const rawPhone = prefills[mobileFieldKey].trim();
    if (rawPhone.startsWith('+')) {
      const sortedIsd = [...COUNTRY_ISD_CODES].sort((a, b) => b.code.length - a.code.length);
      const matched = sortedIsd.find((c) => rawPhone.startsWith(c.code));
      if (matched) {
        activeCountryCode = matched.code;
        activeLocalMobile = rawPhone.slice(matched.code.length).replace(/\D+/g, '');
      } else {
        activeLocalMobile = rawPhone.replace(/\D+/g, '');
      }
    } else {
      activeLocalMobile = rawPhone.replace(/\D+/g, '');
    }
  }
  const fullPhone = buildPreviewFullPhone(activeCountryCode, activeLocalMobile);
  const isVerified = isPreviewMobileVerified(fullPhone);

  const hiddenFields = fields.filter((f) => f.hidden && f.type !== 'file');
  const visibleFields = fields.filter((f) => !f.hidden);
  const sampleQuery = fields
    .filter((f) => f.allowPrefill !== false && f.type !== 'file')
    .slice(0, 3)
    .map((f) => `${(f.paramName || f.key).trim() || f.key}=${encodeURIComponent(f.defaultValue || `sample_${f.key}`)}`)
    .join('&');

  return `
    <div class="space-y-6">
      <button type="button" data-nav="careers" class="text-xs font-medium text-blue-700 hover:underline">&larr; Back to Open Positions</button>

      <div class="grid grid-cols-1 lg:grid-cols-5 gap-6">
        <div class="lg:col-span-2 bg-white border border-slate-200 rounded-lg p-6 h-fit space-y-5">
          <div>
            <h1 class="font-display text-xl font-bold text-slate-900">${esc(job.title)}</h1>
            <div class="text-xs text-slate-500 mt-1.5 flex flex-wrap items-center gap-2">
              <span>${esc(job.department)}</span>
              <span>·</span>
              <span>${esc(job.location)}</span>
              <span>·</span>
              <span>${esc(workModeLabel(job.workMode))}</span>
            </div>
            ${job.salaryRange ? `<div class="mt-2 font-mono text-sm font-medium text-slate-900">${esc(job.salaryRange)}</div>` : ''}
          </div>
          <div class="border-t border-slate-200 pt-4">
            <h2 class="text-xs font-semibold text-slate-800 mb-1.5">Role Overview</h2>
            <p class="text-sm text-slate-600 whitespace-pre-line">${esc(job.description)}</p>
          </div>
          <div class="border-t border-slate-200 pt-4">
            <h2 class="text-xs font-semibold text-slate-800 mb-1.5">Requirements</h2>
            <p class="text-sm text-slate-600 whitespace-pre-line">${esc(job.requirements)}</p>
          </div>
        </div>

        <div class="lg:col-span-3 bg-white border border-slate-200 rounded-lg p-7 space-y-5">
          <div>
            <h2 class="font-display text-xl font-semibold text-slate-900">${esc(selectedAppForm?.name || 'Candidate Application Form')}</h2>
            <p class="text-sm text-slate-500 mt-1">
              ${
                selectedAppForm?.description
                  ? esc(selectedAppForm.description)
                  : otpRequired
                    ? `All fields marked with <span class="text-red-600">*</span> are required. Mobile verification via Firebase Phone Auth (${esc(appData.settings.firebase.projectId || 'Configure in Settings')}) is required before submitting.`
                    : 'Please complete the application fields below. Fields marked with * are required.'
              }
            </p>
          </div>

          ${
            selectedAppForm && selectedAppForm.submissionSettings?.allowQueryPrefill !== false
              ? `<form id="preview-query-prefill-form" class="bg-slate-50 border border-slate-200 rounded-md p-3 flex flex-wrap items-center gap-2">
                  <span class="text-[11px] font-semibold text-slate-700">URL Query Prefill:</span>
                  <input type="text" name="queryStr" value="${esc(ui.previewQueryString)}" placeholder="?${esc(sampleQuery || 'name=Jordan&email=jordan@example.com')}" class="flex-1 min-w-[180px] px-2.5 py-1.5 text-xs font-mono border border-slate-300 rounded bg-white" />
                  <button type="submit" class="px-3 py-1.5 rounded bg-slate-900 text-white text-[11px] font-semibold">Apply</button>
                  ${sampleQuery ? `<button type="button" data-action="apply-sample-query" data-query="?${esc(sampleQuery)}" class="px-2.5 py-1.5 rounded border border-slate-300 bg-white text-[11px] font-medium text-slate-700 hover:bg-slate-100">Sample</button>` : ''}
                </form>`
              : ''
          }

          <form id="candidate-apply-form" data-job-id="${job.id}" data-otp-required="${otpRequired ? '1' : '0'}" class="space-y-5">
            ${hiddenFields
              .map(
                (hf) =>
                  `<input type="hidden" name="field__${esc(hf.key)}" value="${esc(prefills[hf.key] ?? '')}" />`
              )
              .join('')}

            ${
              visibleFields.length === 0
                ? `<div class="rounded-md border border-slate-200 bg-slate-50 p-4 text-sm text-slate-600">
                    All fields on this application form are configured as hidden or system-managed. Click submit to send your application.
                  </div>`
                : `<div class="grid grid-cols-1 md:grid-cols-12 gap-4">
                    ${visibleFields
                      .map((f) => {
                        const fieldName = `field__${f.key}`;
                        const reqAttr = f.required ? 'required' : '';
                        const prefill = prefills[f.key] ?? '';

                        if (mobileFieldKey && f.key === mobileFieldKey) {
                          return `
                            <div class="${getFieldColSpanClass(f, true)} border border-slate-200 rounded-md p-4 bg-slate-50/70 space-y-3">
                              <input type="hidden" name="${esc(fieldName)}" id="apply-full-mobile" value="${esc(fullPhone)}" />
                              <div class="flex items-center justify-between gap-2">
                                <label class="block text-xs font-semibold text-slate-800">${esc(f.label)} ${f.required ? '<span class="text-red-600">*</span>' : ''}</label>
                                <span id="preview-otp-status" class="text-xs font-medium ${isVerified ? 'text-emerald-700' : otpRequired ? 'text-amber-700' : 'text-slate-500'}">
                                  ${isVerified ? 'Verified' : otpRequired ? 'Verification Required' : 'OTP Optional'}
                                </span>
                              </div>
                              <div class="flex flex-col sm:flex-row gap-2">
                                <select id="apply-country-code" name="countryCode" ${reqAttr} aria-label="Country ISD Code" class="sm:w-44 px-3 py-2 border border-slate-300 bg-white rounded-md text-sm font-mono text-slate-800">
                                  ${COUNTRY_ISD_CODES.map(
                                    (c, idx) =>
                                      `<option value="${esc(c.code)}" ${activeCountryCode === c.code && (c.iso !== 'CA' || idx === 0) ? 'selected' : ''}>${esc(c.iso)} (${esc(c.code)}) — ${esc(c.name)}</option>`
                                  ).join('')}
                                </select>
                                <input type="tel" name="localMobileNumber" id="apply-mobile-input" value="${esc(activeLocalMobile)}" ${reqAttr} inputmode="numeric" placeholder="9876543210" class="flex-1 px-3 py-2 border border-slate-300 bg-white rounded-md text-sm font-mono" />
                                ${
                                  otpRequired
                                    ? `<button type="button" id="preview-send-otp-btn" data-action="send-otp" class="${isVerified ? 'hidden ' : ''}px-4 py-2 bg-slate-900 text-white text-xs font-medium rounded-md hover:bg-slate-800 whitespace-nowrap">Send OTP</button>`
                                    : ''
                                }
                                <span id="preview-mobile-verified-badge" class="${isVerified ? '' : 'hidden '}inline-flex items-center justify-center gap-1.5 px-3.5 py-2 bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs font-semibold rounded-md whitespace-nowrap">
                                  <svg class="w-3.5 h-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                    <path fill-rule="evenodd" d="M16.704 5.29a1 1 0 010 1.414l-7.25 7.25a1 1 0 01-1.414 0l-3.25-3.25a1 1 0 011.414-1.414l2.543 2.543 6.543-6.543a1 1 0 011.414 0z" clip-rule="evenodd" />
                                  </svg>
                                  Verified
                                </span>
                              </div>

                              <div id="preview-otp-verify-row" class="${otpRequired && ui.otpSentCode && !isVerified ? '' : 'hidden '}flex gap-2 pt-1">
                                <input type="text" id="apply-otp-code" maxlength="6" inputmode="numeric" placeholder="Enter 6-digit OTP" class="flex-1 px-3 py-2 border border-slate-300 bg-white rounded-md text-sm font-mono" />
                                <button type="button" data-action="verify-otp" class="px-4 py-2 bg-emerald-700 text-white text-xs font-medium rounded-md hover:bg-emerald-800 whitespace-nowrap">Verify OTP</button>
                              </div>

                              <p id="preview-otp-message" class="text-xs text-slate-600">${esc(ui.otpMessage)}</p>
                            </div>
                          `;
                        }

                        const colSpanClass = getFieldColSpanClass(f);
                        let inputMarkup = '';
                        if (f.type === 'textarea') {
                          inputMarkup = `<textarea name="${esc(fieldName)}" rows="3" ${reqAttr} class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm">${esc(prefill)}</textarea>`;
                        } else if (f.type === 'select') {
                          const opts = f.options.split(',').map((o) => o.trim()).filter(Boolean);
                          inputMarkup = `<select name="${esc(fieldName)}" ${reqAttr} class="w-full px-3 py-2 border border-slate-300 bg-white rounded-md text-sm">
                            <option value="">-- Select --</option>
                            ${opts.map((o) => `<option value="${esc(o)}" ${prefill === o ? 'selected' : ''}>${esc(o)}</option>`).join('')}
                          </select>`;
                        } else if (f.type === 'checkbox') {
                          inputMarkup = `<label class="inline-flex items-center gap-2 text-sm text-slate-700 pt-1">
                            <input type="checkbox" name="${esc(fieldName)}" value="Yes" ${prefill === 'Yes' ? 'checked' : ''} ${reqAttr} class="rounded border-slate-300" />
                            <span>Yes / Confirmed</span>
                          </label>`;
                        } else if (f.type === 'file') {
                          const allowedExts = getSafeAllowedExtensions(f.options);
                          const acceptAttr = allowedExts.map((ext) => `.${ext}`).join(',');
                          inputMarkup = `<input type="file" name="${esc(fieldName)}" accept="${esc(acceptAttr)}" ${reqAttr} class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-md file:border file:border-slate-300 file:bg-white file:text-slate-700" />
                            <p class="text-[11px] text-slate-500 mt-1">Accepted: ${esc(allowedExts.join(', ').toUpperCase())} (max 10 MB)</p>`;
                        } else {
                          const htmlType = f.type === 'phone' ? 'tel' : f.type;
                          inputMarkup = `<input type="${htmlType}" name="${esc(fieldName)}" value="${esc(prefill)}" ${reqAttr} class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />`;
                        }

                        return `<div class="${colSpanClass}">
                          <label class="block text-xs font-medium text-slate-700 mb-1">
                            ${esc(f.label)} ${f.required ? '<span class="text-red-600">*</span>' : '<span class="text-slate-400 font-normal">(Optional)</span>'}
                          </label>
                          ${inputMarkup}
                        </div>`;
                      })
                      .join('')}
                  </div>`
            }

            <button type="submit" id="preview-apply-submit-btn" ${otpRequired && !isVerified ? 'disabled' : ''} class="w-full py-2.5 px-5 bg-blue-700 text-white text-sm font-medium rounded-md hover:bg-blue-800 disabled:bg-slate-300 disabled:cursor-not-allowed">
              ${esc(selectedAppForm?.submissionSettings.submitButtonLabel || 'Submit Application & Generate Tracking ID')}
            </button>
          </form>
        </div>
      </div>
    </div>
  `;
}

function renderCareersTrackView(): string {
  const code = ui.trackingCode.trim().toUpperCase();
  const app = appData.applications.find((a) => a.trackingCode.toUpperCase() === code);
  const job = app ? getJobById(app.jobId) : undefined;
  const wfStages = app ? resolveJobWorkflow(appData, job) : [];
  const pipelineStages = app ? getPipelineStages(wfStages) : [];
  const currentStage = app ? findWorkflowStage(wfStages, app.status, appData.settings.defaultWorkflow) : undefined;
  const currentStepIdx = app ? getStageStepIndex(wfStages, app.status) : -1;
  const theme = getActiveTheme();
  const brand = getCompanyName();

  return `
    <div class="space-y-6">
      ${renderPublicPortalBar()}

      <div class="max-w-3xl mx-auto space-y-6">
        <div>
          <h1 class="font-display text-2xl font-bold tracking-tight text-slate-900">Real-Time Application Status Tracker</h1>
          <p class="text-sm text-slate-600 mt-1">Candidates track live workflow updates using their unique Tracking ID (polled via <code>/careers/track/{code}/status.json</code> in Laravel).</p>
        </div>

        <form id="track-lookup-form" class="flex gap-2">
          <input type="text" name="code" value="${esc(ui.trackingCode)}" placeholder="APP-2026-48219" required class="flex-1 px-4 py-2.5 border border-slate-300 bg-white rounded-md text-sm font-mono uppercase" />
          <button type="submit" class="px-5 py-2.5 bg-slate-900 text-white text-sm font-medium rounded-md hover:bg-slate-800 whitespace-nowrap">Track Status</button>
        </form>

        <div class="text-xs text-slate-500 flex flex-wrap items-center gap-2">
          <span>Sample IDs:</span>
          ${appData.applications
            .slice(0, 3)
            .map(
              (a) =>
                `<button type="button" data-track-code="${esc(a.trackingCode)}" class="font-mono ${theme.accentText} hover:underline">${esc(a.trackingCode)}</button>`
            )
            .join('<span>·</span>')}
          <span>·</span>
          <button type="button" data-track-code="APP-2026-INVALID" class="font-mono text-amber-700 hover:underline">Test Invalid Code</button>
        </div>

        ${
          app && currentStage
            ? `
          <div class="bg-white border border-slate-200 rounded-lg p-6 space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-200 pb-4">
              <div>
                <div class="font-mono text-xs text-slate-500">${esc(app.trackingCode)} · Mobile OTP Verified</div>
                <h2 class="font-display text-xl font-bold text-slate-900 mt-0.5">${esc(app.fullName)}</h2>
                <div class="text-sm text-slate-600">${esc(job?.title ?? 'Unknown Role')} · ${esc(job?.department ?? '')}</div>
              </div>
              <div class="text-right">
                <div class="text-xs text-slate-500">Current Stage</div>
                <div class="text-base font-semibold ${toneTextClass(getStageTone(currentStage))}">${esc(currentStage.label)}</div>
                <div class="text-xs text-slate-500 mt-0.5">Live synced with HR workflow</div>
              </div>
            </div>

            <ol class="grid grid-cols-2 md:grid-cols-6 gap-2">
              ${pipelineStages
                .map((st, idx) => {
                  const done = currentStepIdx >= idx && currentStepIdx !== -1;
                  return `
                    <li class="border rounded-md p-2.5 text-xs ${
                      done ? `${theme.accentSoft} font-semibold` : 'border-slate-200 bg-slate-50 text-slate-500'
                    }">
                      <div class="font-mono text-[10px]">${String(idx + 1).padStart(2, '0')}</div>
                      <div class="mt-0.5 leading-snug">${esc(st.label)}</div>
                    </li>
                  `;
                })
                .join('')}
            </ol>

            ${
              app.interviewAt
                ? `<div class="p-4 border border-blue-200 bg-blue-50/70 rounded-md text-sm text-blue-950">
                    <div class="font-semibold text-xs text-blue-800">Upcoming Interview Schedule</div>
                    <div class="mt-1 font-mono text-xs">${esc(app.interviewAt.replace('T', ' '))} ${app.interviewLocation ? `· ${esc(app.interviewLocation)}` : ''}</div>
                  </div>`
                : ''
            }

            <div>
              <h3 class="font-display text-sm font-semibold text-slate-900 mb-3">Candidate Timeline</h3>
              <ul class="divide-y divide-slate-200 border border-slate-200 rounded-md">
                ${app.history
                  .filter((h) => h.visibleToCandidate)
                  .map((h) => {
                    const st = findWorkflowStage(wfStages, h.toStatus, appData.settings.defaultWorkflow);
                    return `
                      <li class="p-4">
                        <div class="flex items-center justify-between text-xs">
                          <span class="font-semibold text-slate-900">${esc(st.label)}</span>
                          <span class="font-mono text-slate-500 tabular-nums">${esc(h.timestamp)}</span>
                        </div>
                        <p class="text-sm text-slate-600 mt-1">${esc(h.notes)}</p>
                      </li>
                    `;
                  })
                  .join('')}
              </ul>
            </div>
          </div>
        `
            : code
              ? `
          <div class="bg-white border border-slate-200 rounded-xl overflow-hidden shadow-xs">
            <div class="h-1.5 w-full" style="background-color:${theme.accentHex}"></div>
            <div class="p-8 sm:p-10">
              <div class="flex flex-col items-center text-center">
                <div class="w-14 h-14 rounded-full bg-amber-50 border border-amber-200 flex items-center justify-center text-amber-700 mb-5">
                  <svg xmlns="http://www.w3.org/2000/svg" class="w-7 h-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <circle cx="11" cy="11" r="8"></circle>
                    <path d="m21 21-4.3-4.3"></path>
                    <path d="M11 8v3"></path>
                    <path d="M11 14h.01"></path>
                  </svg>
                </div>

                <div class="text-xs font-mono uppercase tracking-wider text-amber-700 font-semibold">Tracking Lookup Failed</div>
                <h2 class="font-display text-2xl font-bold tracking-tight text-slate-900 mt-1.5">Incorrect Application Tracking Number</h2>
                <p class="text-sm text-slate-600 mt-2.5 max-w-md leading-relaxed">
                  We couldn&rsquo;t locate a candidate record at <strong class="text-slate-900">${esc(brand)}</strong> matching the tracking code you entered.
                </p>

                <div class="mt-5 inline-flex items-center gap-2.5 px-4 py-2 rounded-md border border-slate-200 bg-slate-50">
                  <span class="text-xs text-slate-500">Entered Code:</span>
                  <span class="font-mono text-sm font-semibold text-slate-900 tracking-wide">${esc(code)}</span>
                </div>
              </div>

              <div class="mt-7 pt-6 border-t border-slate-200 rounded-lg bg-slate-50/70 p-5">
                <h3 class="font-display text-xs font-semibold uppercase tracking-wide text-slate-700 mb-3">Quick things to check</h3>
                <ul class="space-y-2 text-xs text-slate-600">
                  <li class="flex items-start gap-2.5">
                    <span class="font-mono text-slate-400 mt-0.5">01</span>
                    <span>Confirm the format starts with <code class="font-mono text-slate-800 bg-white px-1.5 py-0.5 rounded border border-slate-200">APP-2026-XXXXX</code> including hyphens.</span>
                  </li>
                  <li class="flex items-start gap-2.5">
                    <span class="font-mono text-slate-400 mt-0.5">02</span>
                    <span>Check for commonly confused characters (such as <code class="font-mono text-slate-800">0</code> vs. <code class="font-mono text-slate-800">O</code>) and extra spaces.</span>
                  </li>
                  <li class="flex items-start gap-2.5">
                    <span class="font-mono text-slate-400 mt-0.5">03</span>
                    <span>Copy the tracking ID directly from your submission confirmation from ${esc(brand)}.</span>
                  </li>
                </ul>
              </div>

              <div class="mt-7 pt-6 border-t border-slate-200 flex flex-wrap items-center justify-between gap-3">
                <button type="button" data-nav="careers" class="px-4 py-2 border border-slate-300 bg-white text-slate-800 text-xs font-medium rounded-md hover:bg-slate-50 whitespace-nowrap">
                  &larr; Browse Open Positions
                </button>
                <div class="flex items-center gap-4 text-xs">
                  ${
                    appData.settings.companyEmail
                      ? `<a href="mailto:${esc(appData.settings.companyEmail)}" class="font-medium ${theme.accentText} hover:underline whitespace-nowrap">Contact ${esc(brand)} HR</a>`
                      : ''
                  }
                  <button type="button" data-action="clear-track" class="text-slate-500 hover:text-slate-800 whitespace-nowrap">Clear Search</button>
                </div>
              </div>
            </div>
          </div>
        `
              : ''
        }
      </div>

      <div class="text-center text-xs text-slate-500 pt-2">
        &copy; 2026 ${esc(brand)}. All rights reserved.
      </div>
    </div>
  `;
}

function renderLaravelCodeView(): string {
  const term = ui.sourceSearch.trim().toLowerCase();
  const filteredFiles = LARAVEL_FILES.filter(
    (f) => !term || f.path.toLowerCase().includes(term) || f.language.toLowerCase().includes(term)
  );
  const selected =
    LARAVEL_FILES.find((f) => f.path === ui.selectedSourcePath) ?? filteredFiles[0] ?? LARAVEL_FILES[0];

  return `
    <div class="space-y-5">
      <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
          <h1 class="font-display text-2xl font-bold tracking-tight text-slate-900">Laravel 11 &amp; MySQL Source Codebase</h1>
          <p class="text-sm text-slate-500 mt-1">Pure PHP 8.2+, Laravel 11, Blade, and MySQL source files located in <code>/laravel-hrms/</code> (zero React or Node required to deploy).</p>
        </div>
        <div class="flex items-center gap-2">
          <button type="button" data-action="copy-source" class="px-3.5 py-2 border border-slate-300 bg-white text-xs font-medium text-slate-700 rounded-md hover:bg-slate-50 whitespace-nowrap">Copy Active File</button>
          <button type="button" data-action="download-laravel" class="px-4 py-2 bg-blue-700 text-white text-xs font-medium rounded-md hover:bg-blue-800 whitespace-nowrap">Download Full Project (.sh)</button>
        </div>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-12 border border-slate-200 rounded-lg bg-white overflow-hidden min-h-[600px]">
        <div class="lg:col-span-4 border-r border-slate-200 flex flex-col">
          <div class="p-3 border-b border-slate-200 bg-slate-50">
            <input type="text" id="source-search-input" value="${esc(ui.sourceSearch)}" placeholder="Filter ${LARAVEL_FILES.length} PHP / Blade files..." class="w-full px-3 py-1.5 bg-white border border-slate-300 rounded text-xs" />
          </div>
          <div class="flex-1 overflow-y-auto max-h-[620px] divide-y divide-slate-100">
            ${filteredFiles
              .map(
                (file) => `
              <button type="button" data-select-file="${esc(file.path)}" class="w-full text-left px-4 py-2.5 text-xs transition-colors flex items-center justify-between gap-2 ${
                selected?.path === file.path
                  ? 'bg-slate-900 text-white font-medium'
                  : 'text-slate-700 hover:bg-slate-50'
              }">
                <span class="font-mono truncate">${esc(file.path)}</span>
                <span class="text-[10px] shrink-0 ${selected?.path === file.path ? 'text-slate-300' : 'text-slate-400'}">${esc(file.language)}</span>
              </button>
            `
              )
              .join('')}
          </div>
        </div>

        <div class="lg:col-span-8 flex flex-col min-w-0 bg-slate-950 text-slate-100">
          <div class="px-5 py-3 border-b border-slate-800 flex items-center justify-between text-xs">
            <span class="font-mono text-slate-200 truncate">laravel-hrms/${esc(selected?.path ?? '')}</span>
            <span class="font-mono text-slate-400 shrink-0">${selected ? selected.content.split('\n').length : 0} lines · ${esc(selected?.language ?? '')}</span>
          </div>
          <pre class="flex-1 p-5 overflow-auto max-h-[620px] text-xs font-mono leading-relaxed text-slate-200"><code>${esc(selected?.content ?? '')}</code></pre>
        </div>
      </div>
    </div>
  `;
}

function renderMainContent(): string {
  switch (ui.view) {
    case 'dashboard':
      return renderDashboardView();
    case 'jobs':
      return renderJobsView();
    case 'job_form':
      return renderJobFormView();
    case 'applications':
      return renderApplicationsView();
    case 'application_detail':
      return renderApplicationDetailView();
    case 'forms':
      return renderFormsIndexView(appData, ui.showCreateFormModal);
    case 'form_settings':
      return renderFormSettingsView(appData, ui.selectedFormId ?? appData.forms[0]?.id ?? 1, ui.formSettingsTab);
    case 'form_submit':
      return renderFormSubmitView(
        appData,
        ui.selectedFormId ?? appData.forms[0]?.id ?? 1,
        ui.parentEntryIdForForm,
        ui.lastFormConfirmation,
        ui.previewQueryString
      );
    case 'workflows_dashboard':
      return renderWorkflowDashboardView(appData, ui.workflowDashTab, {
        formId: ui.wfStatusFormFilter,
        status: ui.wfStatusStateFilter,
        showSubmitter: ui.wfShowSubmitter,
        showLastUpdated: ui.wfShowLastUpdated,
      });
    case 'workflow_detail':
      return renderWorkflowDetailView(appData, ui.selectedWorkflowEntryId ?? appData.formEntries[0]?.id ?? 0);
    case 'roles':
      return renderRolesView();
    case 'role_form':
      return renderRoleFormView();
    case 'settings':
      return renderSettingsView();
    case 'installer':
      return renderInstallerView();
    case 'login_preview':
      return renderLoginPreviewView();
    case 'careers':
      return renderCareersView();
    case 'careers_apply':
      return renderCareersApplyView();
    case 'careers_track':
      return renderCareersTrackView();
    case 'laravel_code':
      return renderLaravelCodeView();
  }
}

function render(): void {
  const root = document.getElementById('root');
  if (!root) return;

  document.title = `${getCompanyName()} — HRMS`;
  const theme = getActiveTheme();
  const isHorizontal = appData.settings.menuStyle === 'top-horizontal';

  const toastHtml = ui.toast
    ? `<div class="mb-6 px-4 py-3 rounded-md text-sm border ${
        ui.toast.type === 'error'
          ? 'border-red-200 bg-red-50 text-red-800'
          : ui.toast.type === 'info'
            ? 'border-blue-200 bg-blue-50 text-blue-800'
            : 'border-emerald-200 bg-emerald-50 text-emerald-800'
      }">${esc(ui.toast.message)}</div>`
    : '';

  const attachmentModalHtml = ui.previewAttachmentModal
    ? (() => {
        const m = ui.previewAttachmentModal;
        const safeUrl = isSafePreviewDataUrl(m.dataUrl) ? m.dataUrl : '';
        const isImg = m.mimeType.startsWith('image/');
        const isPdf = m.mimeType === 'application/pdf';
        return `
          <div class="fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-[1px] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="Attachment Preview">
            <div class="bg-white rounded-xl border border-slate-200 shadow-2xl max-w-4xl w-full max-h-[90vh] flex flex-col overflow-hidden">
              <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between gap-4 bg-slate-50">
                <div class="min-w-0">
                  <div class="text-xs font-semibold text-slate-500 uppercase tracking-wide">${esc(m.title)}</div>
                  <div class="font-mono text-sm font-bold text-slate-900 truncate">${esc(m.name)} ${m.sizeLabel ? `<span class="text-xs font-normal text-slate-500">(${esc(m.sizeLabel)})</span>` : ''}</div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                  ${
                    safeUrl
                      ? `<a href="${esc(safeUrl)}" download="${esc(m.name)}" class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-100">Download</a>`
                      : ''
                  }
                  <button type="button" data-action="close-attachment-modal" class="px-3 py-1.5 rounded-lg bg-slate-900 text-white text-xs font-semibold hover:bg-slate-800">Close</button>
                </div>
              </div>
              <div class="p-5 overflow-auto bg-slate-100 flex-1 flex items-center justify-center">
                ${
                  !safeUrl
                    ? '<div class="text-sm text-slate-500">Preview unavailable for this file format.</div>'
                    : isImg
                      ? `<img src="${esc(safeUrl)}" alt="${esc(m.name)}" class="max-h-[72vh] max-w-full rounded border border-slate-200 bg-white object-contain shadow-sm" />`
                      : isPdf
                        ? `<embed src="${esc(safeUrl)}" type="application/pdf" class="w-full h-[72vh] rounded border border-slate-200 bg-white" />`
                        : `<div class="bg-white border border-slate-200 rounded-lg p-6 text-center space-y-3 max-w-md">
                             <div class="font-mono text-sm font-semibold text-slate-800">${esc(m.name)}</div>
                             <p class="text-xs text-slate-500">Inline browser rendering is available for PDF, image, and text files. Use Download to open this file locally.</p>
                             <a href="${esc(safeUrl)}" download="${esc(m.name)}" class="inline-block px-4 py-2 rounded-lg brand-btn-primary text-xs font-semibold">Download File</a>
                           </div>`
                }
              </div>
            </div>
          </div>
        `;
      })()
    : '';

  root.innerHTML = `
    <div class="min-h-screen ${isHorizontal ? 'flex flex-col' : 'flex'} ${theme.canvasBg} text-slate-900">
      ${renderNavigationShell()}
      <div class="flex-1 flex flex-col min-w-0">
        <header class="h-14 bg-white border-b border-slate-200 px-8 flex items-center justify-between gap-6 shrink-0">
          <div class="text-sm text-slate-500 truncate">${esc(getBreadcrumb())}</div>
          <div class="flex items-center gap-3 shrink-0">${renderHeaderActions()}</div>
        </header>
        <main class="flex-1 p-8 max-w-7xl w-full mx-auto">
          ${toastHtml}
          ${renderMainContent()}
        </main>
      </div>
    </div>
    ${attachmentModalHtml}
  `;
}

// Event Delegation (Zero Dead Clicks, Zero React)
document.addEventListener('click', (event) => {
  const target = event.target as HTMLElement | null;
  if (!target) return;

  const navEl = target.closest<HTMLElement>('[data-nav]');
  if (navEl) {
    const nextView = navEl.dataset.nav as WorkspaceView;
    ui.view = nextView;
    render();
    return;
  }

  const settingsTabEl = target.closest<HTMLElement>('[data-open-settings-tab]');
  if (settingsTabEl) {
    const tab = settingsTabEl.dataset.openSettingsTab as UiState['settingsTab'];
    if (tab === 'appearance' && !isSuperAdmin()) {
      showToast('Only Super Admins can manage Settings > Appearance.', 'error');
      return;
    }
    if (tab === 'workflow') {
      ui.settingsWorkflowDraft = cloneWorkflowStages(appData.settings.defaultWorkflow);
    }
    ui.view = 'settings';
    ui.settingsTab = tab;
    render();
    return;
  }

  const wfActionEl = target.closest<HTMLElement>('[data-wf-action]');
  if (wfActionEl) {
    const wfTarget = wfActionEl.dataset.wfTarget as 'default' | 'job';
    const wfAction = wfActionEl.dataset.wfAction;
    const wfIndex = Number(wfActionEl.dataset.wfIndex ?? -1);
    const list = getWorkflowDraft(wfTarget);
    let mutated = false;

    if (wfAction === 'add') {
      const insertAt = list.findIndex((s) => s.type === 'hired' || s.type === 'exit');
      const newStage: WorkflowStage = {
        key: `custom_stage_${list.length + 1}`,
        label: 'New Stage',
        description: 'Candidate is progressing through this stage.',
        type: 'pipeline',
        isTerminal: false,
        isNegative: false,
        requiresInterview: false,
        requiresOfferApproval: false,
      };
      if (insertAt === -1) {
        list.push(newStage);
      } else {
        list.splice(insertAt, 0, newStage);
      }
      mutated = true;
    } else if (wfAction === 'up' && wfIndex > 0 && wfIndex < list.length) {
      const tmp = list[wfIndex - 1];
      list[wfIndex - 1] = list[wfIndex];
      list[wfIndex] = tmp;
      mutated = true;
    } else if (wfAction === 'down' && wfIndex >= 0 && wfIndex < list.length - 1) {
      const tmp = list[wfIndex + 1];
      list[wfIndex + 1] = list[wfIndex];
      list[wfIndex] = tmp;
      mutated = true;
    } else if (wfAction === 'remove' && wfIndex >= 0 && wfIndex < list.length && list.length > 2) {
      list.splice(wfIndex, 1);
      mutated = true;
    } else if (wfAction === 'reset') {
      if (wfTarget === 'default') {
        ui.settingsWorkflowDraft = cloneWorkflowStages(SYSTEM_DEFAULT_WORKFLOW);
      } else {
        ui.jobWorkflowDraft = cloneWorkflowStages(appData.settings.defaultWorkflow);
      }
      mutated = true;
    }

    if (mutated) {
      const container = document.querySelector(`[data-wf-builder="${wfTarget}"]`);
      if (container) {
        const canEdit = wfTarget === 'default' ? hasPermission(appData, 'settings.manage') : true;
        const resetLabel = wfTarget === 'default' ? 'Reset to System Default' : 'Copy from Default Workflow';
        container.outerHTML = renderPreviewWorkflowBuilder(wfTarget, getWorkflowDraft(wfTarget), canEdit, resetLabel);
      } else {
        render();
      }
      return;
    }
  }

  const installerEl = target.closest<HTMLElement>('[data-installer-goto]');
  if (installerEl) {
    ui.installerStep = Number(installerEl.dataset.installerGoto) as 1 | 2 | 3 | 4 | 5 | 6;
    render();
    return;
  }

  const pickThemeEl = target.closest<HTMLElement>('[data-pick-theme]');
  if (pickThemeEl) {
    if (ui.view === 'settings' && !isSuperAdmin()) {
      showToast('Only Super Admins can change the color theme.', 'error');
      return;
    }
    appData.settings.uiTheme = pickThemeEl.dataset.pickTheme as ThemeKey;
    saveAppData(appData);
    render();
    return;
  }

  const pickMenuEl = target.closest<HTMLElement>('[data-pick-menu]');
  if (pickMenuEl) {
    if (ui.view === 'settings' && !isSuperAdmin()) {
      showToast('Only Super Admins can change the menu style.', 'error');
      return;
    }
    appData.settings.menuStyle = pickMenuEl.dataset.pickMenu as MenuStyleKey;
    saveAppData(appData);
    render();
    return;
  }

  const pickLoginEl = target.closest<HTMLElement>('[data-pick-login]');
  if (pickLoginEl) {
    if (ui.view === 'settings' && !isSuperAdmin()) {
      showToast('Only Super Admins can change the login page style.', 'error');
      return;
    }
    appData.settings.loginStyle = pickLoginEl.dataset.pickLogin as LoginStyleKey;
    saveAppData(appData);
    render();
    return;
  }

  const jobFilterEl = target.closest<HTMLElement>('[data-job-filter]');
  if (jobFilterEl) {
    ui.jobStatusFilter = jobFilterEl.dataset.jobFilter as 'all' | 'active' | 'inactive';
    render();
    return;
  }

  const toggleJobEl = target.closest<HTMLElement>('[data-toggle-job]');
  if (toggleJobEl) {
    const id = Number(toggleJobEl.dataset.toggleJob);
    const job = getJobById(id);
    if (job) {
      job.status = job.status === 'active' ? 'inactive' : 'active';
      saveAppData(appData);
      showToast(`Job "${job.title}" is now ${job.status}.`);
    }
    return;
  }

  const editJobEl = target.closest<HTMLElement>('[data-edit-job]');
  if (editJobEl) {
    const jobId = Number(editJobEl.dataset.editJob);
    const job = getJobById(jobId);
    ui.editingJobId = jobId;
    ui.jobUseDefaultWorkflow = job ? job.useDefaultWorkflow : true;
    ui.jobWorkflowDraft = cloneWorkflowStages(
      job && !job.useDefaultWorkflow && Array.isArray(job.customWorkflow) && job.customWorkflow.length >= 2
        ? job.customWorkflow
        : appData.settings.defaultWorkflow
    );
    ui.view = 'job_form';
    render();
    return;
  }

  const deleteJobEl = target.closest<HTMLElement>('[data-delete-job]');
  if (deleteJobEl) {
    const id = Number(deleteJobEl.dataset.deleteJob);
    const job = getJobById(id);
    if (job) {
      appData.jobs = appData.jobs.filter((j) => j.id !== id);
      appData.applications = appData.applications.filter((a) => a.jobId !== id);
      saveAppData(appData);
      showToast(`Deleted job "${job.title}".`, 'info');
    }
    return;
  }

  const filterAppsJobEl = target.closest<HTMLElement>('[data-filter-apps-by-job]');
  if (filterAppsJobEl) {
    ui.appJobFilter = filterAppsJobEl.dataset.filterAppsByJob ?? '';
    ui.view = 'applications';
    render();
    return;
  }

  const openAppEl = target.closest<HTMLElement>('[data-open-app]');
  if (openAppEl) {
    ui.selectedApplicationId = Number(openAppEl.dataset.openApp);
    ui.view = 'application_detail';
    render();
    return;
  }

  const trackCodeEl = target.closest<HTMLElement>('[data-track-code]');
  if (trackCodeEl) {
    ui.trackingCode = trackCodeEl.dataset.trackCode ?? '';
    ui.view = 'careers_track';
    render();
    return;
  }

  const applyJobEl = target.closest<HTMLElement>('[data-apply-job]');
  if (applyJobEl) {
    ui.selectedJobIdForApply = Number(applyJobEl.dataset.applyJob);
    ui.otpMobile = '';
    ui.otpSentCode = null;
    ui.otpVerified = false;
    ui.otpMessage = '';
    ui.view = 'careers_apply';
    render();
    return;
  }

  const editRoleEl = target.closest<HTMLElement>('[data-edit-role]');
  if (editRoleEl) {
    ui.editingRoleId = Number(editRoleEl.dataset.editRole);
    ui.view = 'role_form';
    render();
    return;
  }

  const deleteRoleEl = target.closest<HTMLElement>('[data-delete-role]');
  if (deleteRoleEl) {
    const id = Number(deleteRoleEl.dataset.deleteRole);
    const role = appData.roles.find((r) => r.id === id);
    if (role && !role.isSystem) {
      appData.roles = appData.roles.filter((r) => r.id !== id);
      if (appData.activeRoleSlug === role.slug) {
        appData.activeRoleSlug = 'super-admin';
      }
      saveAppData(appData);
      showToast(`Role "${role.name}" deleted.`, 'info');
    }
    return;
  }

  const selectFileEl = target.closest<HTMLElement>('[data-select-file]');
  if (selectFileEl) {
    ui.selectedSourcePath = selectFileEl.dataset.selectFile ?? ui.selectedSourcePath;
    render();
    return;
  }

  const actionEl = target.closest<HTMLElement>('[data-action]');
  if (actionEl) {
    const action = actionEl.dataset.action;
    if (action === 'new-job') {
      ui.editingJobId = null;
      ui.jobUseDefaultWorkflow = true;
      ui.jobWorkflowDraft = cloneWorkflowStages(appData.settings.defaultWorkflow);
      ui.view = 'job_form';
      render();
    } else if (action === 'new-role') {
      ui.editingRoleId = null;
      ui.view = 'role_form';
      render();
    } else if (action === 'skip-redis') {
      appData.settings.redis.enabled = false;
      appData.settings.redis.skipped = true;
      saveAppData(appData);
      ui.installerStep = 4;
      showToast('Redis skipped. Configured database driver for Laravel sessions & cache.', 'info');
    } else if (action === 'send-otp') {
      const countrySelect = document.getElementById('apply-country-code') as HTMLSelectElement | null;
      const mobileInput = document.getElementById('apply-mobile-input') as HTMLInputElement | null;
      const otpRow = document.getElementById('preview-otp-verify-row');
      const msgEl = document.getElementById('preview-otp-message');
      const fullPhone = buildPreviewFullPhone(countrySelect?.value ?? '+91', mobileInput?.value ?? '');

      if (!/^\+\d{7,16}$/.test(fullPhone)) {
        ui.otpMessage = 'Select a country ISD code and enter a valid mobile number (6 to 15 digits).';
        if (msgEl) msgEl.textContent = ui.otpMessage;
        return;
      }

      if (isPreviewMobileVerified(fullPhone)) {
        syncApplyMobileVerificationDom();
        return;
      }

      const generatedCode = String(Math.floor(100000 + Math.random() * 900000));
      ui.otpCountryCode = countrySelect?.value ?? '+91';
      ui.otpMobile = mobileInput?.value.trim() ?? '';
      ui.otpSentCode = generatedCode;
      ui.otpMessage = `Firebase OTP dispatched to ${fullPhone}. Preview verification code: ${generatedCode}`;
      otpRow?.classList.remove('hidden');
      if (msgEl) msgEl.textContent = ui.otpMessage;
    } else if (action === 'verify-otp') {
      const countrySelect = document.getElementById('apply-country-code') as HTMLSelectElement | null;
      const mobileInput = document.getElementById('apply-mobile-input') as HTMLInputElement | null;
      const codeInput = document.getElementById('apply-otp-code') as HTMLInputElement | null;
      const msgEl = document.getElementById('preview-otp-message');
      const entered = codeInput?.value.trim() ?? '';
      const fullPhone = buildPreviewFullPhone(countrySelect?.value ?? '+91', mobileInput?.value ?? '');

      if (entered && entered === ui.otpSentCode && /^\+\d{7,16}$/.test(fullPhone)) {
        if (!ui.verifiedMobiles.includes(fullPhone)) {
          ui.verifiedMobiles.push(fullPhone);
        }
        ui.otpSentCode = null;
        ui.otpVerified = true;
        ui.otpMessage = 'Mobile number verified via Firebase OTP. You may now submit your application.';
        syncApplyMobileVerificationDom();
        if (msgEl) msgEl.textContent = ui.otpMessage;
      } else {
        ui.otpMessage = 'Invalid 6-digit OTP code. Please check the code and retry.';
        if (msgEl) msgEl.textContent = ui.otpMessage;
      }
    } else if (action === 'copy-source') {
      const file = LARAVEL_FILES.find((f) => f.path === ui.selectedSourcePath);
      if (file && navigator.clipboard) {
        navigator.clipboard.writeText(file.content).then(() => {
          showToast(`Copied laravel-hrms/${file.path} to clipboard.`);
        });
      }
    } else if (action === 'download-laravel') {
      downloadLaravelProjectBundle();
      showToast('Downloaded laravel-hrms-mysql.sh bundle containing all Laravel & MySQL files.');
    } else if (action === 'clear-track') {
      ui.trackingCode = '';
      render();
    } else if (action === 'toggle-auth') {
      ui.isLoggedIn = !ui.isLoggedIn;
      showToast(
        ui.isLoggedIn
          ? 'Signed in — home page now shows Dashboard and /login redirects to Dashboard.'
          : 'Signed out — home page now shows Login button.',
        'info'
      );
    } else if (action === 'test-settings-smtp' || action === 'test-install-smtp') {
      const isInstall = action === 'test-install-smtp';
      const form = document.getElementById(isInstall ? 'installer-step4-form' : 'settings-smtp-form') as HTMLFormElement | null;
      const emailInput = document.getElementById(isInstall ? 'preview-install-test-email' : 'preview-settings-test-email') as HTMLInputElement | null;
      const statusBox = document.getElementById(isInstall ? 'preview-install-smtp-status' : 'preview-settings-smtp-status');
      const saveBtn = document.getElementById(isInstall ? 'preview-install-smtp-save' : 'preview-settings-smtp-save') as HTMLButtonElement | null;
      const hintEl = document.getElementById('preview-settings-smtp-hint');

      const showSmtpStatus = (ok: boolean, msg: string): void => {
        if (!statusBox) return;
        statusBox.textContent = msg;
        statusBox.className = ok
          ? 'rounded-md px-3 py-2 text-xs border bg-emerald-50 border-emerald-200 text-emerald-800'
          : 'rounded-md px-3 py-2 text-xs border bg-red-50 border-red-200 text-red-700';
      };

      if (!form) return;
      const fd = new FormData(form);
      const host = String(fd.get('host') ?? '').trim();
      const port = Number(fd.get('port') ?? 0);
      const username = String(fd.get('username') ?? '').trim();
      const fromAddress = String(fd.get('fromAddress') ?? '').trim();
      const testEmail = (emailInput?.value ?? '').trim();

      if (!host || !port || !username || !fromAddress) {
        if (isInstall) ui.installSmtpTested = false;
        else ui.settingsSmtpTested = false;
        if (saveBtn) saveBtn.disabled = true;
        showSmtpStatus(false, 'Please complete SMTP host, port, username, and from address before testing.');
        return;
      }

      if (!testEmail || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(testEmail)) {
        if (isInstall) ui.installSmtpTested = false;
        else ui.settingsSmtpTested = false;
        if (saveBtn) saveBtn.disabled = true;
        showSmtpStatus(false, 'Please enter a valid recipient email address to send the test email.');
        emailInput?.focus();
        return;
      }

      if (isInstall) ui.installSmtpTested = true;
      else ui.settingsSmtpTested = true;
      if (saveBtn) saveBtn.disabled = false;
      if (!isInstall && hintEl) {
        hintEl.textContent = 'Test email verified. You can now save your SMTP credentials.';
      }
      showSmtpStatus(true, `Test email sent to ${testEmail} via ${host}:${port}. You may now save your SMTP credentials.`);
    } else if (action === 'go-view') {
      const nextView = actionEl.dataset.view as WorkspaceView | undefined;
      if (nextView) {
        ui.view = nextView;
        render();
      }
    } else if (action === 'toggle-create-form') {
      ui.showCreateFormModal = !ui.showCreateFormModal;
      render();
    } else if (action === 'open-form-settings') {
      ui.selectedFormId = Number(actionEl.dataset.formId ?? appData.forms[0]?.id ?? 1);
      ui.formSettingsTab = (actionEl.dataset.tab as FormSettingsTab) || 'submission';
      ui.view = 'form_settings';
      render();
    } else if (action === 'open-form-submit') {
      ui.selectedFormId = Number(actionEl.dataset.formId ?? appData.forms[0]?.id ?? 1);
      ui.parentEntryIdForForm = actionEl.dataset.parentEntryId ? Number(actionEl.dataset.parentEntryId) : null;
      ui.lastFormConfirmation = null;
      ui.view = 'form_submit';
      render();
    } else if (action === 'switch-wf-tab') {
      ui.workflowDashTab = (actionEl.dataset.tab as WorkflowDashTab) || 'inbox';
      ui.view = 'workflows_dashboard';
      render();
    } else if (action === 'open-workflow-detail') {
      ui.selectedWorkflowEntryId = Number(actionEl.dataset.entryId ?? 0);
      ui.view = 'workflow_detail';
      render();
    } else if (action === 'restart-workflow') {
      const entryId = Number(actionEl.dataset.entryId ?? 0);
      const entry = appData.formEntries.find((e) => e.id === entryId);
      if (entry) {
        restartPreviewWorkflow(appData, entry, `${appData.settings.superAdmin.name} (${getActiveRole(appData).name})`);
        saveAppData(appData);
        showToast(`Workflow restarted from Step 1 for ${entry.entryCode}.`, 'info');
      }
    } else if (action === 'view-workflow-attachment' || action === 'download-workflow-attachment') {
      const entryId = Number(actionEl.dataset.entryId ?? 0);
      const fieldKey = actionEl.dataset.field ?? '';
      const entry = appData.formEntries.find((e) => e.id === entryId);
      const form = entry ? appData.forms.find((f) => f.id === entry.formId) : undefined;
      if (entry && fieldKey) {
        const items = resolvePreviewEntryAttachments(form, entry);
        const att = items.find((a) => a.key === fieldKey);
        if (att && att.hasFile) {
          const meta: FormAttachmentMeta = att.meta ?? {
            name: att.filename || fieldKey,
            sizeLabel: att.sizeLabel,
            mimeType: 'image/svg+xml',
            dataUrl: createSampleAttachmentDataUrl(att.label, `${att.filename} · Entry ${entry.entryCode}`),
          };
          if (action === 'download-workflow-attachment') {
            triggerAttachmentDownload(meta);
          } else {
            ui.previewAttachmentModal = {
              title: `${form?.name ?? 'Workflow'} — ${att.label}`,
              name: meta.name,
              sizeLabel: meta.sizeLabel,
              mimeType: meta.mimeType,
              dataUrl: meta.dataUrl,
            };
            render();
          }
        } else {
          showToast('No file has been uploaded for this field yet.', 'info');
        }
      }
    } else if (action === 'view-app-attachment' || action === 'download-app-attachment') {
      const appId = Number(actionEl.dataset.appId ?? 0);
      const fieldKey = actionEl.dataset.field ?? 'resume';
      const app = appData.applications.find((a) => a.id === appId);
      if (app) {
        const items = resolveApplicationAttachmentItems(app);
        const att = items.find((a) => a.key === fieldKey);
        if (att && att.hasFile) {
          const meta: FormAttachmentMeta = att.meta ?? {
            name: att.filename || fieldKey,
            sizeLabel: att.sizeLabel,
            mimeType: 'image/svg+xml',
            dataUrl: createSampleAttachmentDataUrl(`${app.fullName} — ${att.label}`, `${att.filename} · ${app.trackingCode}`),
          };
          if (action === 'download-app-attachment') {
            triggerAttachmentDownload(meta);
          } else {
            ui.previewAttachmentModal = {
              title: `${app.fullName} (${app.trackingCode}) — ${att.label}`,
              name: meta.name,
              sizeLabel: meta.sizeLabel,
              mimeType: meta.mimeType,
              dataUrl: meta.dataUrl,
            };
            render();
          }
        } else {
          showToast('No attachment found for this application field.', 'info');
        }
      }
    } else if (action === 'close-attachment-modal') {
      ui.previewAttachmentModal = null;
      render();
    } else if (action === 'apply-sample-query') {
      ui.previewQueryString = actionEl.dataset.query ?? '';
      render();
    } else if (action === 'add-form-field') {
      const f = appData.forms.find((x) => x.id === Number(actionEl.dataset.formId));
      if (f) {
        const n = f.fields.length + 1;
        f.fields.push({
          key: `custom_field_${n}`,
          label: `Custom Field ${n}`,
          type: 'text',
          required: false,
          options: '',
          defaultValue: '',
          width: '1/2',
          hidden: false,
          allowPrefill: true,
          paramName: '',
        });
        saveAppData(appData);
        render();
      }
    } else if (action === 'delete-form-field') {
      const f = appData.forms.find((x) => x.id === Number(actionEl.dataset.formId));
      const idx = Number(actionEl.dataset.idx ?? -1);
      if (f && idx >= 0 && f.fields.length > 1) {
        f.fields.splice(idx, 1);
        saveAppData(appData);
        render();
      }
    } else if (action === 'move-form-field') {
      const f = appData.forms.find((x) => x.id === Number(actionEl.dataset.formId));
      const idx = Number(actionEl.dataset.idx ?? -1);
      const dir = actionEl.dataset.dir;
      const swap = dir === 'up' ? idx - 1 : idx + 1;
      if (f && idx >= 0 && swap >= 0 && swap < f.fields.length) {
        const tmp = f.fields[idx];
        f.fields[idx] = f.fields[swap];
        f.fields[swap] = tmp;
        saveAppData(appData);
        render();
      }
    } else if (action === 'add-confirmation') {
      const f = appData.forms.find((x) => x.id === Number(actionEl.dataset.formId));
      if (f) {
        const rule: FormConfirmationRule = {
          id: `conf_${Date.now()}`,
          name: `Confirmation ${f.confirmations.length + 1}`,
          isDefault: false,
          isActive: true,
          type: 'text',
          message: 'Thank you {submitter_name}! Entry {entry_code} has been recorded.',
          pageRoute: '',
          redirectUrl: '',
          queryString: '',
          disableAutoFormat: false,
          condition: { enabled: true, field: f.fields[0]?.key ?? '', operator: 'is', value: '' },
        };
        f.confirmations.push(rule);
        saveAppData(appData);
        render();
      }
    } else if (action === 'duplicate-confirmation') {
      const f = appData.forms.find((x) => x.id === Number(actionEl.dataset.formId));
      const idx = Number(actionEl.dataset.idx ?? -1);
      if (f && f.confirmations[idx]) {
        const clone = JSON.parse(JSON.stringify(f.confirmations[idx])) as FormConfirmationRule;
        clone.id = `conf_${Date.now()}`;
        clone.name = `${clone.name} (Copy)`;
        clone.isDefault = false;
        f.confirmations.splice(idx + 1, 0, clone);
        saveAppData(appData);
        render();
      }
    } else if (action === 'delete-confirmation') {
      const f = appData.forms.find((x) => x.id === Number(actionEl.dataset.formId));
      const idx = Number(actionEl.dataset.idx ?? -1);
      if (f && idx >= 0 && !f.confirmations[idx]?.isDefault) {
        f.confirmations.splice(idx, 1);
        saveAppData(appData);
        render();
      }
    } else if (action === 'add-notification') {
      const f = appData.forms.find((x) => x.id === Number(actionEl.dataset.formId));
      if (f) {
        const rule: FormNotificationRule = {
          id: `notif_${Date.now()}`,
          name: `Notification ${f.notifications.length + 1}`,
          isActive: true,
          event: 'form_submitted',
          sendToType: 'role',
          sendToEmail: '',
          sendToField: f.fields.find((x) => x.type === 'email')?.key ?? '',
          sendToRole: 'hr-manager',
          fromName: '{company_name} HR',
          fromEmail: appData.settings.smtp.fromAddress || 'hr@company.com',
          replyTo: '',
          cc: '',
          bcc: '',
          subject: 'New {form_name} entry ({entry_code})',
          message: 'A new submission ({entry_code}) was received from {submitter_name}.',
          attachFiles: false,
          disableAutoFormat: false,
          condition: { enabled: false, field: f.fields[0]?.key ?? '', operator: 'is', value: '' },
        };
        f.notifications.push(rule);
        saveAppData(appData);
        render();
      }
    } else if (action === 'duplicate-notification') {
      const f = appData.forms.find((x) => x.id === Number(actionEl.dataset.formId));
      const idx = Number(actionEl.dataset.idx ?? -1);
      if (f && f.notifications[idx]) {
        const clone = JSON.parse(JSON.stringify(f.notifications[idx])) as FormNotificationRule;
        clone.id = `notif_${Date.now()}`;
        clone.name = `${clone.name} (Copy)`;
        f.notifications.splice(idx + 1, 0, clone);
        saveAppData(appData);
        render();
      }
    } else if (action === 'delete-notification') {
      const f = appData.forms.find((x) => x.id === Number(actionEl.dataset.formId));
      const idx = Number(actionEl.dataset.idx ?? -1);
      if (f && idx >= 0) {
        f.notifications.splice(idx, 1);
        saveAppData(appData);
        render();
      }
    } else if (action === 'add-wf-step') {
      const f = appData.forms.find((x) => x.id === Number(actionEl.dataset.formId));
      if (f) {
        f.workflow.steps.push(createDefaultStep(f.workflow.steps.length + 1));
        saveAppData(appData);
        render();
      }
    } else if (action === 'duplicate-wf-step') {
      const f = appData.forms.find((x) => x.id === Number(actionEl.dataset.formId));
      const idx = Number(actionEl.dataset.idx ?? -1);
      if (f && f.workflow.steps[idx]) {
        const clone = JSON.parse(JSON.stringify(f.workflow.steps[idx]));
        clone.id = `step_copy_${Date.now()}`;
        clone.name = `${clone.name} (Copy)`;
        f.workflow.steps.splice(idx + 1, 0, clone);
        saveAppData(appData);
        render();
      }
    } else if (action === 'delete-wf-step') {
      const f = appData.forms.find((x) => x.id === Number(actionEl.dataset.formId));
      const idx = Number(actionEl.dataset.idx ?? -1);
      if (f && idx >= 0) {
        f.workflow.steps.splice(idx, 1);
        saveAppData(appData);
        render();
      }
    } else if (action === 'move-wf-step') {
      const f = appData.forms.find((x) => x.id === Number(actionEl.dataset.formId));
      const idx = Number(actionEl.dataset.idx ?? -1);
      const dir = actionEl.dataset.dir;
      const swap = dir === 'up' ? idx - 1 : idx + 1;
      if (f && idx >= 0 && swap >= 0 && swap < f.workflow.steps.length) {
        const tmp = f.workflow.steps[idx];
        f.workflow.steps[idx] = f.workflow.steps[swap];
        f.workflow.steps[swap] = tmp;
        saveAppData(appData);
        render();
      }
    } else if (action === 'add-incoming-webhook') {
      const f = appData.forms.find((x) => x.id === Number(actionEl.dataset.formId));
      if (f) {
        const newWh: IncomingWebhookConfig = {
          id: `wh_${Date.now().toString(36)}`,
          name: `Incoming Webhook ${f.incomingWebhooks.length + 1}`,
          isActive: true,
          apiVersion: 'rest',
          apiKey: generateWebhookToken('whk', 12),
          apiSecret: generateWebhookToken('whs', 18),
          requireHttps: true,
          validateRules: false,
          fieldMapping: f.fields.slice(0, 3).map((fld) => `${fld.key}=${fld.key}`).join('\n'),
        };
        f.incomingWebhooks.push(newWh);
        saveAppData(appData);
        showToast(`Created incoming webhook "${newWh.name}" with fresh API Key & Secret.`);
      }
    } else if (action === 'delete-incoming-webhook') {
      const f = appData.forms.find((x) => x.id === Number(actionEl.dataset.formId));
      const idx = Number(actionEl.dataset.idx ?? -1);
      if (f && idx >= 0 && f.incomingWebhooks[idx]) {
        f.incomingWebhooks.splice(idx, 1);
        saveAppData(appData);
        render();
      }
    } else if (action === 'regen-incoming-webhook-keys') {
      const f = appData.forms.find((x) => x.id === Number(actionEl.dataset.formId));
      const idx = Number(actionEl.dataset.idx ?? -1);
      if (f && f.incomingWebhooks[idx]) {
        f.incomingWebhooks[idx].apiKey = generateWebhookToken('whk', 12);
        f.incomingWebhooks[idx].apiSecret = generateWebhookToken('whs', 18);
        saveAppData(appData);
        showToast('Regenerated API Key & Secret for incoming webhook.', 'info');
      }
    } else if (action === 'regen-step-webhook-keys') {
      const f = appData.forms.find((x) => x.id === Number(actionEl.dataset.formId));
      const idx = Number(actionEl.dataset.idx ?? -1);
      if (f && f.workflow.steps[idx]) {
        f.workflow.steps[idx].apiKey = generateWebhookToken('whk', 12);
        f.workflow.steps[idx].apiSecret = generateWebhookToken('whs', 18);
        saveAppData(appData);
        showToast('Regenerated callback API Key & Secret for workflow step.', 'info');
      }
    } else if (action === 'export-form-json') {
      const f = appData.forms.find((x) => x.id === Number(actionEl.dataset.formId));
      if (f) {
        const bundle = {
          version: '1.0',
          exported_at: new Date().toISOString(),
          form: {
            name: f.name,
            slug: f.slug,
            category: f.category,
            description: f.description,
            status: f.status,
            fields: f.fields,
            submission_settings: f.submissionSettings,
            dashboard_display: f.dashboardDisplay,
            confirmations: f.confirmations,
            notifications: f.notifications,
            workflow: f.workflow,
            incoming_webhooks: f.incomingWebhooks,
          },
        };
        const blob = new Blob([JSON.stringify(bundle, null, 2)], { type: 'application/json' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `${f.slug}-workflow-export.json`;
        document.body.appendChild(a);
        a.click();
        a.remove();
        URL.revokeObjectURL(url);
        showToast(`Exported "${f.name}" (including ${f.incomingWebhooks.length} incoming webhook(s) & ${f.workflow.steps.length} workflow steps).`);
      }
    } else if (action === 'reset-demo') {
      appData = createInitialData();
      saveAppData(appData);
      ui.settingsWorkflowDraft = cloneWorkflowStages(appData.settings.defaultWorkflow);
      ui.jobUseDefaultWorkflow = true;
      ui.jobWorkflowDraft = cloneWorkflowStages(appData.settings.defaultWorkflow);
      showToast('Preview data reset to initial seeded state.', 'info');
    }
  }
});

document.addEventListener('change', (event) => {
  const target = event.target as HTMLElement | null;
  if (!target) return;

  if (target.id === 'active-role-switcher') {
    const select = target as HTMLSelectElement;
    appData.activeRoleSlug = select.value;
    saveAppData(appData);
    showToast(`Switched preview role to ${getActiveRole(appData).name}.`, 'info');
  } else if (target.id === 'app-job-filter') {
    ui.appJobFilter = (target as HTMLSelectElement).value;
    render();
  } else if (target.id === 'app-status-filter') {
    ui.appStatusFilter = (target as HTMLSelectElement).value;
    render();
  } else if (target.id === 'apply-country-code') {
    ui.otpSentCode = null;
    syncApplyMobileVerificationDom();
  } else if (target.hasAttribute('data-settings-smtp-field')) {
    if (ui.settingsSmtpTested) {
      ui.settingsSmtpTested = false;
      const saveBtn = document.getElementById('preview-settings-smtp-save') as HTMLButtonElement | null;
      const statusBox = document.getElementById('preview-settings-smtp-status');
      const hintEl = document.getElementById('preview-settings-smtp-hint');
      if (saveBtn) saveBtn.disabled = true;
      if (hintEl) hintEl.textContent = 'Send a successful test email to unlock saving.';
      if (statusBox) {
        statusBox.textContent = 'SMTP details changed. Please send a new test email before saving.';
        statusBox.className = 'rounded-md px-3 py-2 text-xs border bg-amber-50 border-amber-200 text-amber-800';
      }
    }
  } else if (target.id === 'preview-job-application-form-select') {
    const val = (target as HTMLSelectElement).value;
    const summaryBox = document.getElementById('preview-job-form-summary');
    if (summaryBox) {
      const selected = val ? appData.forms.find((f) => String(f.id) === val) : undefined;
      summaryBox.innerHTML = selected
        ? `<span>${esc(selected.name)} — ${esc(selected.description || 'Custom HRMS form')} (${selected.fields.length} fields, ${selected.confirmations.length} confirmations, ${selected.notifications.length} notifications, ${selected.workflow.steps.length} workflow steps).</span>
           <button type="button" data-action="open-form-settings" data-form-id="${selected.id}" data-tab="submission" class="font-medium text-blue-700 hover:underline whitespace-nowrap">Configure Selected Form &rarr;</button>`
        : `<span>Using the system default Job Application Form with built-in candidate fields.</span>`;
    }
  } else if (target.id === 'preview-use-default-workflow') {
    const checked = (target as HTMLInputElement).checked;
    ui.jobUseDefaultWorkflow = checked;
    const defaultBox = document.getElementById('preview-job-default-workflow-box');
    const customBox = document.getElementById('preview-job-custom-workflow-box');
    if (checked) {
      defaultBox?.classList.remove('hidden');
      customBox?.classList.add('hidden');
    } else {
      defaultBox?.classList.add('hidden');
      customBox?.classList.remove('hidden');
    }
  } else if (target.hasAttribute('data-wf-field')) {
    const wfTarget = target.getAttribute('data-wf-target') as 'default' | 'job';
    const wfIndex = Number(target.getAttribute('data-wf-index') ?? -1);
    const field = target.getAttribute('data-wf-field');
    const stage = getWorkflowDraft(wfTarget)[wfIndex];
    if (stage) {
      if (field === 'type') {
        const val = (target as HTMLSelectElement).value as WorkflowStageType;
        stage.type = val;
        stage.isTerminal = val === 'hired' || val === 'exit';
        stage.isNegative = val === 'exit';
        syncWorkflowPreviewBar(wfTarget);
      } else if (field === 'requiresInterview') {
        stage.requiresInterview = (target as HTMLInputElement).checked;
      } else if (field === 'requiresOfferApproval') {
        stage.requiresOfferApproval = (target as HTMLInputElement).checked;
      }
    }
  } else if (target.hasAttribute('data-install-smtp-field')) {
    if (ui.installSmtpTested) {
      ui.installSmtpTested = false;
      const saveBtn = document.getElementById('preview-install-smtp-save') as HTMLButtonElement | null;
      const statusBox = document.getElementById('preview-install-smtp-status');
      if (saveBtn) saveBtn.disabled = true;
      if (statusBox) {
        statusBox.textContent = 'SMTP details changed. Please send a new test email before saving.';
        statusBox.className = 'rounded-md px-3 py-2 text-xs border bg-amber-50 border-amber-200 text-amber-800';
      }
    }
  } else if (target.hasAttribute('data-wf-filter')) {
    const k = target.getAttribute('data-wf-filter');
    const val = (target as HTMLSelectElement).value;
    if (k === 'formId') ui.wfStatusFormFilter = val;
    if (k === 'status') ui.wfStatusStateFilter = val;
    render();
  } else if (target.hasAttribute('data-wf-display')) {
    const k = target.getAttribute('data-wf-display');
    const checked = (target as HTMLInputElement).checked;
    if (k === 'showSubmitter') ui.wfShowSubmitter = checked;
    if (k === 'showLastUpdated') ui.wfShowLastUpdated = checked;
    render();
  } else if (target.hasAttribute('data-form-meta')) {
    const f = appData.forms.find((x) => x.id === Number(target.getAttribute('data-form-id')));
    const key = target.getAttribute('data-form-meta');
    if (f && key) {
      if (key === 'name') f.name = (target as HTMLInputElement).value;
      if (key === 'description') f.description = (target as HTMLInputElement).value;
      if (key === 'status') f.status = (target as HTMLSelectElement).value as 'active' | 'inactive';
      saveAppData(appData);
    }
  } else if (target.hasAttribute('data-form-sub')) {
    const f = appData.forms.find((x) => x.id === Number(target.getAttribute('data-form-id')));
    const key = target.getAttribute('data-form-sub');
    if (f && key) {
      const val = (target as HTMLInputElement).value;
      if (key === 'submitButtonLabel') f.submissionSettings.submitButtonLabel = val;
      if (key === 'maxEntries') f.submissionSettings.maxEntries = val ? Number(val) : null;
      saveAppData(appData);
    }
  } else if (target.hasAttribute('data-form-sub-bool')) {
    const f = appData.forms.find((x) => x.id === Number(target.getAttribute('data-form-id')));
    const key = target.getAttribute('data-form-sub-bool') as keyof HrmsFormRecord['submissionSettings'];
    if (f && key) {
      (f.submissionSettings as Record<string, unknown>)[key] = (target as HTMLInputElement).checked;
      saveAppData(appData);
    }
  } else if (target.hasAttribute('data-field-edit')) {
    const f = appData.forms.find((x) => x.id === Number(target.getAttribute('data-form-id')));
    const idx = Number(target.getAttribute('data-idx') ?? -1);
    const key = target.getAttribute('data-field-edit') as keyof FormFieldDef;
    if (f && f.fields[idx] && key) {
      (f.fields[idx] as unknown as Record<string, unknown>)[key] = (target as HTMLInputElement).value;
      saveAppData(appData);
      if (key === 'type' || key === 'width') render();
    }
  } else if (target.hasAttribute('data-field-bool')) {
    const f = appData.forms.find((x) => x.id === Number(target.getAttribute('data-form-id')));
    const idx = Number(target.getAttribute('data-idx') ?? -1);
    const key = (target.getAttribute('data-field-bool') || 'required') as 'required' | 'hidden' | 'allowPrefill';
    if (f && f.fields[idx]) {
      f.fields[idx][key] = (target as HTMLInputElement).checked;
      saveAppData(appData);
      if (key === 'hidden' || key === 'allowPrefill') render();
    }
  } else if (target.hasAttribute('data-conf-edit')) {
    const f = appData.forms.find((x) => x.id === Number(target.getAttribute('data-form-id')));
    const idx = Number(target.getAttribute('data-idx') ?? -1);
    const key = target.getAttribute('data-conf-edit');
    if (f && f.confirmations[idx] && key) {
      (f.confirmations[idx] as unknown as Record<string, unknown>)[key] = (target as HTMLInputElement).value;
      saveAppData(appData);
      if (key === 'type') render();
    }
  } else if (target.hasAttribute('data-conf-bool')) {
    const f = appData.forms.find((x) => x.id === Number(target.getAttribute('data-form-id')));
    const idx = Number(target.getAttribute('data-idx') ?? -1);
    const key = target.getAttribute('data-conf-bool');
    if (f && f.confirmations[idx] && key) {
      (f.confirmations[idx] as unknown as Record<string, unknown>)[key] = (target as HTMLInputElement).checked;
      saveAppData(appData);
    }
  } else if (target.hasAttribute('data-conf-cond')) {
    const f = appData.forms.find((x) => x.id === Number(target.getAttribute('data-form-id')));
    const idx = Number(target.getAttribute('data-idx') ?? -1);
    const key = target.getAttribute('data-conf-cond');
    if (f && f.confirmations[idx] && key) {
      if (key === 'enabled') f.confirmations[idx].condition.enabled = (target as HTMLInputElement).checked;
      else if (key === 'field') f.confirmations[idx].condition.field = (target as HTMLSelectElement).value;
      else if (key === 'operator') f.confirmations[idx].condition.operator = (target as HTMLSelectElement).value as ConditionOperator;
      else if (key === 'value') f.confirmations[idx].condition.value = (target as HTMLInputElement).value;
      saveAppData(appData);
    }
  } else if (target.hasAttribute('data-notif-edit')) {
    const f = appData.forms.find((x) => x.id === Number(target.getAttribute('data-form-id')));
    const idx = Number(target.getAttribute('data-idx') ?? -1);
    const key = target.getAttribute('data-notif-edit');
    if (f && f.notifications[idx] && key) {
      (f.notifications[idx] as unknown as Record<string, unknown>)[key] = (target as HTMLInputElement).value;
      saveAppData(appData);
      if (key === 'sendToType') render();
    }
  } else if (target.hasAttribute('data-notif-bool')) {
    const f = appData.forms.find((x) => x.id === Number(target.getAttribute('data-form-id')));
    const idx = Number(target.getAttribute('data-idx') ?? -1);
    const key = target.getAttribute('data-notif-bool');
    if (f && f.notifications[idx] && key) {
      (f.notifications[idx] as unknown as Record<string, unknown>)[key] = (target as HTMLInputElement).checked;
      saveAppData(appData);
    }
  } else if (target.hasAttribute('data-notif-cond')) {
    const f = appData.forms.find((x) => x.id === Number(target.getAttribute('data-form-id')));
    const idx = Number(target.getAttribute('data-idx') ?? -1);
    const key = target.getAttribute('data-notif-cond');
    if (f && f.notifications[idx] && key) {
      if (key === 'enabled') f.notifications[idx].condition.enabled = (target as HTMLInputElement).checked;
      else if (key === 'field') f.notifications[idx].condition.field = (target as HTMLSelectElement).value;
      else if (key === 'operator') f.notifications[idx].condition.operator = (target as HTMLSelectElement).value as ConditionOperator;
      else if (key === 'value') f.notifications[idx].condition.value = (target as HTMLInputElement).value;
      saveAppData(appData);
    }
  } else if (target.hasAttribute('data-wf-meta')) {
    const f = appData.forms.find((x) => x.id === Number(target.getAttribute('data-form-id')));
    const key = target.getAttribute('data-wf-meta');
    if (f && key) {
      if (key === 'workflowName') f.workflow.workflowName = (target as HTMLInputElement).value;
      if (key === 'description') f.workflow.description = (target as HTMLInputElement).value;
      saveAppData(appData);
    }
  } else if (target.hasAttribute('data-wf-meta-bool')) {
    const f = appData.forms.find((x) => x.id === Number(target.getAttribute('data-form-id')));
    if (f) {
      f.workflow.isActive = (target as HTMLInputElement).checked;
      saveAppData(appData);
    }
  } else if (target.hasAttribute('data-step-edit')) {
    const f = appData.forms.find((x) => x.id === Number(target.getAttribute('data-form-id')));
    const idx = Number(target.getAttribute('data-idx') ?? -1);
    const key = target.getAttribute('data-step-edit');
    if (f && f.workflow.steps[idx] && key) {
      const val = (target as HTMLInputElement).value;
      if (key === 'dueDays') {
        f.workflow.steps[idx].dueDays = val ? Number(val) : null;
      } else if (key === 'type') {
        const nextType = val as AutomationStepType;
        f.workflow.steps[idx].type = nextType;
        if (nextType === 'incoming_webhook') {
          if (!f.workflow.steps[idx].apiKey) f.workflow.steps[idx].apiKey = generateWebhookToken('whk', 12);
          if (!f.workflow.steps[idx].apiSecret) f.workflow.steps[idx].apiSecret = generateWebhookToken('whs', 18);
          if (!f.workflow.steps[idx].webhookName) f.workflow.steps[idx].webhookName = f.workflow.steps[idx].name;
        }
        saveAppData(appData);
        render();
        return;
      } else if (key === 'highlight') {
        f.workflow.steps[idx].highlight = val as StepHighlight;
        saveAppData(appData);
        render();
        return;
      } else {
        (f.workflow.steps[idx] as unknown as Record<string, unknown>)[key] = val;
        if (key === 'sendToType') {
          saveAppData(appData);
          render();
          return;
        }
      }
      saveAppData(appData);
    }
  } else if (target.hasAttribute('data-step-bool')) {
    const f = appData.forms.find((x) => x.id === Number(target.getAttribute('data-form-id')));
    const idx = Number(target.getAttribute('data-idx') ?? -1);
    const key = target.getAttribute('data-step-bool');
    if (f && f.workflow.steps[idx] && key) {
      (f.workflow.steps[idx] as unknown as Record<string, unknown>)[key] = (target as HTMLInputElement).checked;
      saveAppData(appData);
      if (key === 'isActive') render();
    }
  } else if (target.hasAttribute('data-step-cond')) {
    const f = appData.forms.find((x) => x.id === Number(target.getAttribute('data-form-id')));
    const idx = Number(target.getAttribute('data-idx') ?? -1);
    const key = target.getAttribute('data-step-cond');
    if (f && f.workflow.steps[idx] && key) {
      if (key === 'enabled') f.workflow.steps[idx].condition.enabled = (target as HTMLInputElement).checked;
      else if (key === 'field') f.workflow.steps[idx].condition.field = (target as HTMLSelectElement).value;
      else if (key === 'operator') f.workflow.steps[idx].condition.operator = (target as HTMLSelectElement).value as ConditionOperator;
      else if (key === 'value') f.workflow.steps[idx].condition.value = (target as HTMLInputElement).value;
      saveAppData(appData);
    }
  } else if (target.hasAttribute('data-step-sched')) {
    const f = appData.forms.find((x) => x.id === Number(target.getAttribute('data-form-id')));
    const idx = Number(target.getAttribute('data-idx') ?? -1);
    const key = target.getAttribute('data-step-sched');
    if (f && f.workflow.steps[idx] && key) {
      if (key === 'enabled') f.workflow.steps[idx].schedule.enabled = (target as HTMLInputElement).checked;
      else if (key === 'delayValue') f.workflow.steps[idx].schedule.delayValue = Number((target as HTMLInputElement).value || 0);
      else if (key === 'delayUnit') f.workflow.steps[idx].schedule.delayUnit = (target as HTMLSelectElement).value as 'minutes' | 'hours' | 'days';
      saveAppData(appData);
    }
  } else if (target.hasAttribute('data-step-exp')) {
    const f = appData.forms.find((x) => x.id === Number(target.getAttribute('data-form-id')));
    const idx = Number(target.getAttribute('data-idx') ?? -1);
    const key = target.getAttribute('data-step-exp');
    if (f && f.workflow.steps[idx] && key) {
      if (key === 'enabled') f.workflow.steps[idx].expiration.enabled = (target as HTMLInputElement).checked;
      else if (key === 'days') f.workflow.steps[idx].expiration.days = Number((target as HTMLInputElement).value || 7);
      else if (key === 'action') f.workflow.steps[idx].expiration.action = (target as HTMLSelectElement).value as 'expire_step' | 'mark_rejected' | 'route_next';
      saveAppData(appData);
    }
  } else if (target.hasAttribute('data-step-role')) {
    const f = appData.forms.find((x) => x.id === Number(target.getAttribute('data-form-id')));
    const idx = Number(target.getAttribute('data-idx') ?? -1);
    const roleSlug = target.getAttribute('data-step-role') ?? '';
    const checked = (target as HTMLInputElement).checked;
    if (f && f.workflow.steps[idx] && roleSlug) {
      const roles = f.workflow.steps[idx].assigneeRoles;
      if (checked && !roles.includes(roleSlug)) roles.push(roleSlug);
      if (!checked) f.workflow.steps[idx].assigneeRoles = roles.filter((r) => r !== roleSlug);
      saveAppData(appData);
    }
  } else if (target.hasAttribute('data-step-editable')) {
    const f = appData.forms.find((x) => x.id === Number(target.getAttribute('data-form-id')));
    const idx = Number(target.getAttribute('data-idx') ?? -1);
    const fieldKey = target.getAttribute('data-step-editable') ?? '';
    const checked = (target as HTMLInputElement).checked;
    if (f && f.workflow.steps[idx] && fieldKey) {
      const fields = f.workflow.steps[idx].editableFields;
      if (checked && !fields.includes(fieldKey)) fields.push(fieldKey);
      if (!checked) f.workflow.steps[idx].editableFields = fields.filter((k) => k !== fieldKey);
      saveAppData(appData);
    }
  } else if (target.hasAttribute('data-wh-edit')) {
    const f = appData.forms.find((x) => x.id === Number(target.getAttribute('data-form-id')));
    const idx = Number(target.getAttribute('data-idx') ?? -1);
    const key = target.getAttribute('data-wh-edit');
    if (f && f.incomingWebhooks[idx] && key) {
      (f.incomingWebhooks[idx] as unknown as Record<string, unknown>)[key] = (target as HTMLInputElement).value;
      saveAppData(appData);
      if (key === 'apiVersion') render();
    }
  } else if (target.hasAttribute('data-wh-bool')) {
    const f = appData.forms.find((x) => x.id === Number(target.getAttribute('data-form-id')));
    const idx = Number(target.getAttribute('data-idx') ?? -1);
    const key = target.getAttribute('data-wh-bool');
    if (f && f.incomingWebhooks[idx] && key) {
      (f.incomingWebhooks[idx] as unknown as Record<string, unknown>)[key] = (target as HTMLInputElement).checked;
      saveAppData(appData);
    }
  } else if (target.id === 'import-form-json-input') {
    const input = target as HTMLInputElement;
    const file = input.files?.[0];
    const f = appData.forms.find((x) => x.id === Number(input.getAttribute('data-form-id')));
    if (file && f) {
      const reader = new FileReader();
      reader.onload = () => {
        try {
          const parsed = JSON.parse(String(reader.result ?? '{}'));
          const src = parsed?.form ?? parsed;
          if (!src || typeof src !== 'object') {
            showToast('Invalid form export JSON format.', 'error');
            return;
          }
          if (Array.isArray(src.fields) && src.fields.length > 0) f.fields = src.fields;
          if (Array.isArray(src.confirmations)) f.confirmations = src.confirmations;
          if (Array.isArray(src.notifications)) f.notifications = src.notifications;
          if (src.workflow && Array.isArray(src.workflow.steps)) f.workflow = src.workflow;
          if (Array.isArray(src.incoming_webhooks)) f.incomingWebhooks = src.incoming_webhooks;
          else if (Array.isArray(src.incomingWebhooks)) f.incomingWebhooks = src.incomingWebhooks;
          saveAppData(appData);
          showToast(
            `Imported configuration into "${f.name}" (${f.workflow.steps.length} workflow step(s), ${f.incomingWebhooks.length} incoming webhook(s)).`
          );
        } catch {
          showToast('Could not parse uploaded JSON file.', 'error');
        }
      };
      reader.readAsText(file);
    }
  }
});

document.addEventListener('input', (event) => {
  const target = event.target as HTMLInputElement | null;
  if (!target) return;

  if (target.id === 'job-search-input') {
    ui.jobSearch = target.value;
    render();
    const restored = document.getElementById('job-search-input') as HTMLInputElement | null;
    restored?.focus();
    restored?.setSelectionRange(ui.jobSearch.length, ui.jobSearch.length);
  } else if (target.id === 'app-search-input') {
    ui.appSearch = target.value;
    render();
    const restored = document.getElementById('app-search-input') as HTMLInputElement | null;
    restored?.focus();
    restored?.setSelectionRange(ui.appSearch.length, ui.appSearch.length);
  } else if (target.id === 'source-search-input') {
    ui.sourceSearch = target.value;
    render();
    const restored = document.getElementById('source-search-input') as HTMLInputElement | null;
    restored?.focus();
    restored?.setSelectionRange(ui.sourceSearch.length, ui.sourceSearch.length);
  } else if (target.id === 'apply-mobile-input') {
    ui.otpSentCode = null;
    syncApplyMobileVerificationDom();
  } else if (target.hasAttribute('data-settings-smtp-field') && ui.settingsSmtpTested) {
    ui.settingsSmtpTested = false;
    const saveBtn = document.getElementById('preview-settings-smtp-save') as HTMLButtonElement | null;
    const statusBox = document.getElementById('preview-settings-smtp-status');
    const hintEl = document.getElementById('preview-settings-smtp-hint');
    if (saveBtn) saveBtn.disabled = true;
    if (hintEl) hintEl.textContent = 'Send a successful test email to unlock saving.';
    if (statusBox) {
      statusBox.textContent = 'SMTP details changed. Please send a new test email before saving.';
      statusBox.className = 'rounded-md px-3 py-2 text-xs border bg-amber-50 border-amber-200 text-amber-800';
    }
  } else if (target.hasAttribute('data-wf-field')) {
    const wfTarget = target.getAttribute('data-wf-target') as 'default' | 'job';
    const wfIndex = Number(target.getAttribute('data-wf-index') ?? -1);
    const field = target.getAttribute('data-wf-field');
    const stage = getWorkflowDraft(wfTarget)[wfIndex];
    if (stage) {
      if (field === 'label') {
        stage.label = target.value;
        const heading = document.querySelector(`[data-wf-heading="${wfTarget}-${wfIndex}"]`);
        if (heading) heading.textContent = target.value.trim() || `Stage ${wfIndex + 1}`;
        syncWorkflowPreviewBar(wfTarget);
      } else if (field === 'description') {
        stage.description = target.value;
      }
    }
  } else if (target.hasAttribute('data-install-smtp-field') && ui.installSmtpTested) {
    ui.installSmtpTested = false;
    const saveBtn = document.getElementById('preview-install-smtp-save') as HTMLButtonElement | null;
    const statusBox = document.getElementById('preview-install-smtp-status');
    if (saveBtn) saveBtn.disabled = true;
    if (statusBox) {
      statusBox.textContent = 'SMTP details changed. Please send a new test email before saving.';
      statusBox.className = 'rounded-md px-3 py-2 text-xs border bg-amber-50 border-amber-200 text-amber-800';
    }
  }
});

document.addEventListener('submit', async (event) => {
  const form = event.target as HTMLFormElement | null;
  if (!form) return;
  event.preventDefault();
  const fd = new FormData(form);

  if (form.id === 'job-editor-form') {
    const useDefaultWorkflow = ui.jobUseDefaultWorkflow;
    let customWorkflow: WorkflowStage[] | null = null;

    if (!useDefaultWorkflow) {
      const normalized = normalizeWorkflowStages(ui.jobWorkflowDraft);
      if (getPipelineStages(normalized).length < 2) {
        showToast('Custom workflow must include at least 2 active/final pipeline stages.', 'error');
        return;
      }
      customWorkflow = normalized;
    }

    const rawFormId = String(fd.get('applicationFormId') ?? '').trim();
    const applicationFormId = rawFormId ? Number(rawFormId) : null;

    const payload = {
      title: String(fd.get('title') ?? '').trim(),
      department: String(fd.get('department') ?? '').trim(),
      location: String(fd.get('location') ?? '').trim(),
      employmentType: String(fd.get('employmentType') ?? 'full_time') as JobRecord['employmentType'],
      workMode: String(fd.get('workMode') ?? 'hybrid') as JobRecord['workMode'],
      openings: Math.max(1, Number(fd.get('openings') ?? 1)),
      status: String(fd.get('status') ?? 'active') as 'active' | 'inactive',
      salaryRange: String(fd.get('salaryRange') ?? '').trim(),
      summary: String(fd.get('summary') ?? '').trim(),
      description: String(fd.get('description') ?? '').trim(),
      requirements: String(fd.get('requirements') ?? '').trim(),
      useDefaultWorkflow,
      customWorkflow,
      applicationFormId,
    };

    if (ui.editingJobId) {
      const existing = getJobById(ui.editingJobId);
      if (existing) Object.assign(existing, payload);
      saveAppData(appData);
      ui.view = 'jobs';
      showToast(
        `Updated job "${payload.title}" (${useDefaultWorkflow ? 'Default Workflow' : `Custom Workflow · ${getPipelineStages(customWorkflow!).length} stages`}).`
      );
    } else {
      const nextId = Math.max(0, ...appData.jobs.map((j) => j.id)) + 1;
      appData.jobs.unshift({
        id: nextId,
        code: `JOB-2026-${String(nextId).padStart(3, '0')}`,
        ...payload,
        createdAt: new Date().toISOString().slice(0, 10),
      });
      saveAppData(appData);
      ui.view = 'jobs';
      showToast(
        `Published job opening "${payload.title}" (${useDefaultWorkflow ? 'Default Workflow' : `Custom Workflow · ${getPipelineStages(customWorkflow!).length} stages`}).`
      );
    }
    return;
  }

  if (form.id === 'role-editor-form') {
    const name = String(fd.get('name') ?? '').trim();
    const description = String(fd.get('description') ?? '').trim();
    const perms = fd.getAll('permissions').map((p) => String(p));

    if (ui.editingRoleId) {
      const role = appData.roles.find((r) => r.id === ui.editingRoleId);
      if (role) {
        role.name = name;
        role.description = description;
        if (role.slug !== 'super-admin') {
          role.permissions = perms;
        }
      }
      saveAppData(appData);
      ui.view = 'roles';
      showToast(`Role "${name}" updated.`);
    } else {
      if (perms.length === 0) {
        showToast('Select at least one permission for the role.', 'error');
        return;
      }
      const nextId = Math.max(0, ...appData.roles.map((r) => r.id)) + 1;
      const newRole: RoleRecord = {
        id: nextId,
        name,
        slug: name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, ''),
        description,
        isSystem: false,
        usersCount: 0,
        permissions: perms,
      };
      appData.roles.push(newRole);
      saveAppData(appData);
      ui.view = 'roles';
      showToast(`Created role "${name}" with ${perms.length} permissions.`);
    }
    return;
  }

  if (form.id === 'workflow-transition-form') {
    const appId = Number(form.dataset.appId);
    const app = appData.applications.find((a) => a.id === appId);
    if (!app) return;

    const job = getJobById(app.jobId);
    const wfStages = resolveJobWorkflow(appData, job);
    const toStatus = String(fd.get('toStatus') ?? '') as ApplicationStatusKey;
    const allowed = getAllowedTransitions(wfStages, app.status, appData.settings.defaultWorkflow);
    const targetStage = allowed.find((s) => s.key === toStatus);
    if (!targetStage) {
      showToast('Invalid workflow transition for this job workflow.', 'error');
      return;
    }

    if (targetStage.requiresOfferApproval && !hasPermission(appData, 'applications.approve_offer')) {
      showToast('Your current role does not have offer-approval permission for this stage.', 'error');
      return;
    }

    const notes = String(fd.get('notes') ?? '').trim() || targetStage.description || `Moved to ${targetStage.label}.`;
    const interviewAt = String(fd.get('interviewAt') ?? '').trim();
    const interviewLocation = String(fd.get('interviewLocation') ?? '').trim();
    const visibleToCandidate = fd.get('visibleToCandidate') !== null;

    const previous = app.status;
    app.status = toStatus;
    if (interviewAt) app.interviewAt = interviewAt;
    if (interviewLocation) app.interviewLocation = interviewLocation;

    app.history.unshift({
      fromStatus: previous,
      toStatus,
      notes,
      visibleToCandidate,
      actor: `${appData.settings.superAdmin.name} (${getActiveRole(appData).name})`,
      timestamp: formatNow(),
    });

    saveAppData(appData);
    showToast(`Application ${app.trackingCode} moved to ${targetStage.label}. Real-time tracker updated.`);
    return;
  }

  if (form.id === 'preview-query-prefill-form') {
    ui.previewQueryString = String(fd.get('queryStr') ?? '').trim();
    render();
    return;
  }

  if (form.id === 'candidate-apply-form') {
    const jobId = Number(form.dataset.jobId);
    const job = getJobById(jobId);
    const initialStage = getInitialStage(resolveJobWorkflow(appData, job));
    const jobAppForm = resolveJobApplicationForm(appData, job);
    const fields = jobAppForm?.fields ?? [];
    const mobileField =
      fields.find((f) => !f.hidden && (f.key === 'mobile_number' || f.key === 'phone' || f.type === 'phone')) ?? null;
    const mobileFieldKey = mobileField?.key ?? null;
    const otpRequired = Boolean(
      mobileFieldKey &&
        appData.settings.firebase.otpEnabled &&
        (jobAppForm?.submissionSettings.requireMobileOtp ?? true)
    );

    const submittedData: Record<string, string> = {};
    let mobileNumber = '';

    if (mobileFieldKey) {
      const countryCode = String(fd.get('countryCode') ?? '+91').trim();
      const localMobile = String(fd.get('localMobileNumber') ?? '').trim();
      mobileNumber = buildPreviewFullPhone(countryCode, localMobile);

      if (mobileField?.required && !/^\+\d{7,16}$/.test(mobileNumber)) {
        showToast('Please select a country ISD code and enter a valid mobile number.', 'error');
        return;
      }
      if (mobileNumber && !/^\+\d{7,16}$/.test(mobileNumber)) {
        showToast('Please enter a valid mobile number or leave it blank.', 'error');
        return;
      }
      const mobileIsVerified = isPreviewMobileVerified(mobileNumber);
      if (otpRequired && !mobileIsVerified) {
        showToast('Please verify your mobile number with OTP first.', 'error');
        return;
      }
      if (mobileNumber && appData.applications.some((a) => a.jobId === jobId && a.mobileNumber === mobileNumber)) {
        showToast('This mobile number has already applied for this position.', 'error');
        return;
      }
      submittedData[mobileFieldKey] = mobileNumber;
    }

    const submittedAttachments: Record<string, FormAttachmentMeta> = {};
    for (const f of fields) {
      if (mobileFieldKey && f.key === mobileFieldKey) continue;
      const raw = fd.get(`field__${f.key}`);
      if (raw instanceof File) {
        if (raw.size > 0 && raw.name) {
          const meta = await readUploadedFileMeta(raw, f.label);
          submittedData[f.key] = `${meta.name} (${meta.sizeLabel})`;
          submittedAttachments[f.key] = meta;
        } else {
          submittedData[f.key] = '';
        }
      } else {
        submittedData[f.key] = String(raw ?? '').trim();
      }
    }

    const fullName =
      submittedData.full_name ||
      submittedData.name ||
      submittedData.candidate_name ||
      submittedData.applicant_name ||
      Object.values(submittedData).find((v) => v.length > 0 && !v.includes('@')) ||
      'Candidate';
    const email =
      submittedData.email ||
      submittedData.email_address ||
      submittedData.work_email ||
      Object.values(submittedData).find((v) => v.includes('@')) ||
      '';
    const finalMobile = mobileNumber || submittedData.mobile_number || submittedData.phone || `N/A-${Math.floor(1000 + Math.random() * 8999)}`;
    const mobileIsVerified = Boolean(mobileFieldKey && isPreviewMobileVerified(mobileNumber));

    const nextId = Math.max(0, ...appData.applications.map((a) => a.id)) + 1;
    const trackingCode = `APP-2026-${Math.floor(10000 + Math.random() * 89999)}`;
    const primaryResumeMeta =
      submittedAttachments.resume ??
      submittedAttachments.cv ??
      Object.values(submittedAttachments)[0];

    const newApp: ApplicationRecord = {
      id: nextId,
      trackingCode,
      jobId,
      fullName,
      email,
      mobileNumber: finalMobile,
      mobileVerified: Boolean(mobileFieldKey && (otpRequired || mobileIsVerified)),
      experienceYears: 0,
      currentCompany: '',
      expectedSalary: '',
      portfolioUrl: submittedData.portfolio_url || submittedData.portfolio || submittedData.linkedin || '',
      coverLetter: submittedData.cover_letter || submittedData.cover_note || '',
      resumeName: primaryResumeMeta?.name,
      attachments: submittedAttachments,
      status: initialStage.key,
      createdAt: new Date().toISOString().slice(0, 10),
      history: [
        {
          fromStatus: null,
          toStatus: initialStage.key,
          notes:
            mobileFieldKey && (otpRequired || mobileIsVerified)
              ? 'Application submitted with verified mobile number.'
              : 'Application submitted via public careers portal.',
          visibleToCandidate: true,
          actor: 'Candidate Portal',
          timestamp: formatNow(),
        },
      ],
    };

    if (mobileFieldKey && (otpRequired || mobileIsVerified) && mobileNumber && !ui.verifiedMobiles.includes(mobileNumber)) {
      ui.verifiedMobiles.push(mobileNumber);
    }

    appData.applications.unshift(newApp);

    // Also route through the Job's selected Application Form Workflow Automation Engine
    let confirmationNote = `Application submitted! Tracking ID: ${trackingCode} — Post-submission workflow started.`;
    if (jobAppForm) {
      const { confirmation } = executePreviewFormSubmission(
        appData,
        jobAppForm,
        {
          ...submittedData,
          job_title: submittedData.job_title || job?.title || 'Open Role',
          department: submittedData.department || job?.department || '',
          tracking_code: newApp.trackingCode,
        },
        newApp.fullName || 'Candidate',
        null,
        submittedAttachments
      );
      if (confirmation.message) {
        confirmationNote = `${confirmation.message} (Form: ${jobAppForm.name})`;
      }
    }

    saveAppData(appData);

    ui.trackingCode = trackingCode;
    ui.otpMobile = '';
    ui.otpSentCode = null;
    ui.otpVerified = false;
    ui.otpMessage = '';
    ui.view = 'careers_track';
    showToast(confirmationNote);
    return;
  }

  if (form.id === 'track-lookup-form') {
    ui.trackingCode = String(fd.get('code') ?? '').trim().toUpperCase();
    render();
    return;
  }

  if (form.id === 'default-workflow-settings-form') {
    const normalized = normalizeWorkflowStages(ui.settingsWorkflowDraft);
    if (getPipelineStages(normalized).length < 2) {
      showToast('Default workflow must include at least 2 active/final pipeline stages.', 'error');
      return;
    }
    appData.settings.defaultWorkflow = normalized;
    ui.settingsWorkflowDraft = cloneWorkflowStages(normalized);
    saveAppData(appData);
    showToast(`Default application workflow saved (${getPipelineStages(normalized).length} pipeline stages).`);
    return;
  }

  if (form.id === 'firebase-settings-form') {
    appData.settings.firebase = {
      otpEnabled: fd.get('otpEnabled') !== null,
      apiKey: String(fd.get('apiKey') ?? '').trim(),
      authDomain: String(fd.get('authDomain') ?? '').trim(),
      projectId: String(fd.get('projectId') ?? '').trim(),
      storageBucket: String(fd.get('storageBucket') ?? '').trim(),
      messagingSenderId: String(fd.get('messagingSenderId') ?? '').trim(),
      appId: String(fd.get('appId') ?? '').trim(),
    };
    saveAppData(appData);
    showToast('Firebase Mobile OTP credentials saved.');
    return;
  }

  if (form.id === 'settings-smtp-form') {
    if (!ui.settingsSmtpTested) {
      showToast('Please send a successful test email before saving SMTP credentials.', 'error');
      return;
    }
    appData.settings.smtp = {
      host: String(fd.get('host') ?? '').trim(),
      port: Number(fd.get('port') ?? 587),
      username: String(fd.get('username') ?? '').trim(),
      encryption: String(fd.get('encryption') ?? 'tls') as 'tls' | 'ssl' | 'none',
      fromAddress: String(fd.get('fromAddress') ?? '').trim(),
      fromName: String(fd.get('fromName') ?? '').trim(),
      verified: true,
    };
    ui.settingsSmtpTested = false;
    saveAppData(appData);
    showToast('SMTP credentials verified and saved.');
    return;
  }

  if (form.id === 'redis-settings-form') {
    appData.settings.redis.enabled = fd.get('redisEnabled') !== null;
    saveAppData(appData);
    showToast('Redis settings updated.');
    return;
  }

  if (form.id === 'installer-step2-form') {
    appData.settings.db = {
      host: String(fd.get('host') ?? '127.0.0.1').trim(),
      port: Number(fd.get('port') ?? 3306),
      database: String(fd.get('database') ?? 'meridian_hrms').trim(),
      username: String(fd.get('username') ?? 'root').trim(),
      connected: true,
    };
    saveAppData(appData);
    ui.installerStep = 3;
    showToast('MySQL connection verified. Migrations applied and RBAC roles seeded.');
    return;
  }

  if (form.id === 'installer-step3-form') {
    appData.settings.redis = {
      enabled: true,
      skipped: false,
      host: String(fd.get('host') ?? '127.0.0.1').trim(),
      port: Number(fd.get('port') ?? 6379),
    };
    saveAppData(appData);
    ui.installerStep = 4;
    showToast('Redis connected and enabled for sessions and cache.');
    return;
  }

  if (form.id === 'installer-step4-form') {
    if (!ui.installSmtpTested) {
      showToast('Please send a successful test email before saving SMTP credentials.', 'error');
      return;
    }
    appData.settings.smtp = {
      host: String(fd.get('host') ?? '').trim(),
      port: Number(fd.get('port') ?? 587),
      username: String(fd.get('username') ?? '').trim(),
      encryption: String(fd.get('encryption') ?? 'tls') as 'tls' | 'ssl' | 'none',
      fromAddress: String(fd.get('fromAddress') ?? '').trim(),
      fromName: String(fd.get('fromName') ?? '').trim(),
      verified: true,
    };
    ui.installSmtpTested = false;
    saveAppData(appData);
    ui.installerStep = 5;
    showToast('SMTP test verified and credentials saved.');
    return;
  }

  if (form.id === 'appearance-settings-form') {
    if (!isSuperAdmin()) {
      showToast('Only Super Admins can update Settings > Appearance.', 'error');
      return;
    }
    appData.settings.companyName = String(fd.get('companyName') ?? '').trim() || appData.settings.companyName;
    appData.settings.companyTagline = String(fd.get('companyTagline') ?? '').trim();
    appData.settings.companyEmail = String(fd.get('companyEmail') ?? '').trim();
    appData.settings.companyPhone = String(fd.get('companyPhone') ?? '').trim();
    appData.settings.companyWebsite = String(fd.get('companyWebsite') ?? '').trim();
    appData.settings.companyAddress = String(fd.get('companyAddress') ?? '').trim();
    saveAppData(appData);
    showToast(`Appearance & company branding saved for ${appData.settings.companyName}.`);
    return;
  }

  if (form.id === 'installer-step5-form') {
    const pass = String(fd.get('password') ?? '');
    const confirm = String(fd.get('passwordConfirm') ?? '');
    if (pass !== confirm) {
      showToast('Passwords do not match.', 'error');
      return;
    }
    appData.settings.superAdmin = {
      name: String(fd.get('name') ?? '').trim(),
      email: String(fd.get('email') ?? '').trim(),
    };
    saveAppData(appData);
    ui.installerStep = 6;
    showToast('Super Admin account created. Now select your theme, menu style, login style, and company details.');
    return;
  }

  if (form.id === 'installer-step6-form') {
    appData.settings.companyName = String(fd.get('companyName') ?? '').trim() || appData.settings.companyName;
    appData.settings.companyTagline = String(fd.get('companyTagline') ?? '').trim();
    appData.settings.companyEmail = String(fd.get('companyEmail') ?? '').trim();
    appData.settings.companyPhone = String(fd.get('companyPhone') ?? '').trim();
    appData.settings.companyWebsite = String(fd.get('companyWebsite') ?? '').trim();
    appData.settings.companyAddress = String(fd.get('companyAddress') ?? '').trim();
    appData.settings.installed = true;
    saveAppData(appData);
    ui.view = 'dashboard';
    showToast(`Installation complete! Welcome to ${appData.settings.companyName}.`);
    return;
  }

  if (form.id === 'create-hrms-form') {
    const name = String(fd.get('name') ?? '').trim();
    if (!name) return;
    const slug = name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || `form-${Date.now()}`;
    const newFormId = appData.forms.reduce((m, x) => Math.max(m, x.id), 0) + 1;
    const newForm: HrmsFormRecord = {
      id: newFormId,
      name,
      slug,
      category: (String(fd.get('category') ?? 'custom') as HrmsFormRecord['category']),
      description: String(fd.get('description') ?? '').trim(),
      status: 'active',
      isSystem: false,
      fields: [
        { key: 'full_name', label: 'Full Name', type: 'text', required: true, options: '', defaultValue: '', width: '1/2', hidden: false, allowPrefill: true, paramName: '' },
        { key: 'email', label: 'Email Address', type: 'email', required: true, options: '', defaultValue: '', width: '1/2', hidden: false, allowPrefill: true, paramName: '' },
        { key: 'details', label: 'Request Details', type: 'textarea', required: true, options: '', defaultValue: '', width: 'full', hidden: false, allowPrefill: true, paramName: '' },
      ],
      submissionSettings: {
        requireAuth: false,
        requireMobileOtp: false,
        allowResubmission: true,
        savePartialEnabled: false,
        allowQueryPrefill: true,
        maxEntries: null,
        submitButtonLabel: String(fd.get('submitButtonLabel') ?? 'Submit Form').trim() || 'Submit Form',
      },
      dashboardDisplay: {
        showSubmitter: true,
        showLastUpdated: true,
        displayedFields: ['full_name', 'email'],
      },
      confirmations: [
        {
          id: `conf_default_${newFormId}`,
          name: 'Default Confirmation',
          isDefault: true,
          isActive: true,
          type: 'text',
          message: 'Thank you {submitter_name}! Your {form_name} entry ({entry_code}) has been submitted.',
          pageRoute: '',
          redirectUrl: '',
          queryString: '',
          disableAutoFormat: false,
          condition: { enabled: false, field: 'full_name', operator: 'not_empty', value: '' },
        },
      ],
      notifications: [
        {
          id: `notif_default_${newFormId}`,
          name: 'HR Admin Notification',
          isActive: true,
          event: 'form_submitted',
          sendToType: 'role',
          sendToEmail: '',
          sendToField: 'email',
          sendToRole: 'hr-manager',
          fromName: '{company_name} HRMS',
          fromEmail: appData.settings.smtp.fromAddress || 'hr@company.com',
          replyTo: '{email}',
          cc: '',
          bcc: '',
          subject: 'New {form_name} Submission ({entry_code})',
          message: '{submitter_name} submitted {form_name}. Details: {details}',
          attachFiles: false,
          disableAutoFormat: false,
          condition: { enabled: false, field: 'full_name', operator: 'not_empty', value: '' },
        },
      ],
      workflow: {
        workflowName: `${name} Workflow`,
        description: 'Automated post-submission approval workflow.',
        isActive: true,
        steps: [createDefaultStep(1, { name: 'HR Manager Approval', type: 'approval', highlight: 'blue' })],
      },
      incomingWebhooks: [],
    };
    appData.forms.push(newForm);
    saveAppData(appData);
    ui.showCreateFormModal = false;
    ui.selectedFormId = newFormId;
    ui.formSettingsTab = 'submission';
    ui.view = 'form_settings';
    showToast(`Form "${name}" created! Configure fields, confirmations, notifications, and workflow steps.`);
    return;
  }

  if (form.id === 'dynamic-hrms-submit-form') {
    const formId = Number(form.dataset.formId ?? 0);
    const parentEntryId = form.dataset.parentEntryId ? Number(form.dataset.parentEntryId) : null;
    const hrmsForm = appData.forms.find((f) => f.id === formId);
    if (!hrmsForm) return;
    const submittedData: Record<string, string> = {};
    const submittedAttachments: Record<string, FormAttachmentMeta> = {};
    for (const field of hrmsForm.fields) {
      const raw = fd.get(field.key);
      if (raw instanceof File) {
        if (raw.size > 0 && raw.name) {
          const meta = await readUploadedFileMeta(raw, field.label);
          submittedData[field.key] = `${meta.name} (${meta.sizeLabel})`;
          submittedAttachments[field.key] = meta;
        } else {
          submittedData[field.key] = '';
        }
      } else {
        submittedData[field.key] = String(raw ?? '').trim();
      }
    }
    const actor = `${appData.settings.superAdmin.name} (${getActiveRole(appData).name})`;
    const { entry, confirmation } = executePreviewFormSubmission(
      appData,
      hrmsForm,
      submittedData,
      actor,
      parentEntryId,
      submittedAttachments
    );
    saveAppData(appData);
    ui.lastFormConfirmation = confirmation;
    ui.selectedWorkflowEntryId = entry.id;
    ui.parentEntryIdForForm = null;
    showToast(`Entry ${entry.entryCode} submitted and workflow started.`);
    return;
  }

  if (form.id === 'wf-approval-action-form') {
    const entryId = Number(form.dataset.entryId ?? 0);
    const entry = appData.formEntries.find((e) => e.id === entryId);
    if (!entry) return;
    const hrmsForm = appData.forms.find((f) => f.id === entry.formId);
    const submitter = (event as SubmitEvent).submitter as HTMLButtonElement | null;
    const decision = (submitter?.dataset.decision === 'rejected' ? 'rejected' : 'approved') as 'approved' | 'rejected';
    const comments = String(fd.get('comments') ?? '');
    const editedFields: Record<string, string> = {};
    const editedAttachments: Record<string, FormAttachmentMeta> = {};
    for (const [k, v] of fd.entries()) {
      if (k.startsWith('field__')) {
        const key = k.slice(7);
        if (v instanceof File) {
          if (v.size > 0 && v.name) {
            const label = hrmsForm?.fields.find((f) => f.key === key)?.label ?? key;
            const meta = await readUploadedFileMeta(v, label);
            editedFields[key] = `${meta.name} (${meta.sizeLabel})`;
            editedAttachments[key] = meta;
          }
        } else {
          editedFields[key] = String(v).trim();
        }
      }
    }
    const actor = `${appData.settings.superAdmin.name} (${getActiveRole(appData).name})`;
    const msg = processPreviewApproval(appData, entry, decision, comments, editedFields, actor, editedAttachments);
    saveAppData(appData);
    showToast(msg, decision === 'approved' ? 'success' : 'info');
    return;
  }

  if (form.id === 'wf-user-input-form') {
    const entryId = Number(form.dataset.entryId ?? 0);
    const entry = appData.formEntries.find((e) => e.id === entryId);
    if (!entry) return;
    const hrmsForm = appData.forms.find((f) => f.id === entry.formId);
    const note = String(fd.get('note') ?? '');
    const editedFields: Record<string, string> = {};
    const editedAttachments: Record<string, FormAttachmentMeta> = {};
    for (const [k, v] of fd.entries()) {
      if (k.startsWith('field__')) {
        const key = k.slice(7);
        if (v instanceof File) {
          if (v.size > 0 && v.name) {
            const label = hrmsForm?.fields.find((f) => f.key === key)?.label ?? key;
            const meta = await readUploadedFileMeta(v, label);
            editedFields[key] = `${meta.name} (${meta.sizeLabel})`;
            editedAttachments[key] = meta;
          }
        } else {
          editedFields[key] = String(v).trim();
        }
      }
    }
    const actor = `${appData.settings.superAdmin.name} (${getActiveRole(appData).name})`;
    const msg = processPreviewUserInput(appData, entry, editedFields, note, actor, editedAttachments);
    saveAppData(appData);
    showToast(msg, 'success');
    return;
  }

  if (form.hasAttribute('data-sim-create-webhook')) {
    const formId = Number(form.dataset.formId ?? 0);
    const webhookId = form.getAttribute('data-sim-create-webhook') ?? '';
    const hrmsForm = appData.forms.find((f) => f.id === formId);
    const webhook = hrmsForm?.incomingWebhooks.find((w) => w.id === webhookId);
    if (!hrmsForm || !webhook) return;

    const format = (String(fd.get('format') ?? 'json') as 'json' | 'form-urlencoded' | 'multipart');
    const rawPayload = String(fd.get('payload') ?? '');
    const apiKey = String(fd.get('apiKey') ?? '');
    const apiSecret = String(fd.get('apiSecret') ?? '');

    const parsed = parseIncomingRawPayload(rawPayload, format);
    if (!parsed.ok) {
      showToast(parsed.error || 'Invalid webhook payload.', 'error');
      return;
    }

    const result = triggerPreviewIncomingWebhookCreate(
      appData,
      hrmsForm,
      webhook,
      parsed.payload,
      format,
      apiKey,
      apiSecret
    );
    if (!result.ok || !result.entry) {
      showToast(`HTTP ${result.status}: ${result.error || 'Webhook rejected.'}`, 'error');
      return;
    }

    saveAppData(appData);
    ui.selectedWorkflowEntryId = result.entry.id;
    ui.view = 'workflow_detail';
    showToast(
      `HTTP 201 Created — {"entry_id": ${result.entry.id}, "entry_code": "${result.entry.entryCode}"} — Workflow started!`
    );
    return;
  }

  if (form.id === 'wf-incoming-webhook-sim-form') {
    const entryId = Number(form.dataset.entryId ?? 0);
    const entry = appData.formEntries.find((e) => e.id === entryId);
    if (!entry) return;

    const format = (String(fd.get('format') ?? 'json') as 'json' | 'form-urlencoded' | 'multipart');
    const rawPayload = String(fd.get('payload') ?? '');
    const apiKey = String(fd.get('apiKey') ?? '');
    const apiSecret = String(fd.get('apiSecret') ?? '');

    const parsed = parseIncomingRawPayload(rawPayload, format);
    if (!parsed.ok) {
      showToast(parsed.error || 'Invalid webhook payload.', 'error');
      return;
    }

    const actor = `Incoming Webhook (${appData.settings.superAdmin.name})`;
    const res = resumePreviewIncomingWebhookStep(
      appData,
      entry,
      parsed.payload,
      format,
      actor,
      apiKey,
      apiSecret
    );
    if (!res.ok) {
      showToast(res.message, 'error');
      return;
    }
    saveAppData(appData);
    showToast(res.message, 'success');
    return;
  }
});

let draggingFieldInfo: { formId: number; idx: number } | null = null;

function clearFieldDragHighlights(): void {
  document.querySelectorAll<HTMLElement>('[data-field-card]').forEach((el) => {
    el.classList.remove('ring-2', 'ring-blue-500', 'border-blue-400', 'opacity-60');
  });
}

document.addEventListener('mousedown', (event) => {
  const target = event.target as HTMLElement | null;
  const handle = target?.closest('[data-field-drag-handle]');
  if (!handle) return;
  const card = handle.closest<HTMLElement>('[data-field-card]');
  if (card) {
    card.setAttribute('draggable', 'true');
  }
});

document.addEventListener('mouseup', () => {
  if (draggingFieldInfo) return;
  document.querySelectorAll<HTMLElement>('[data-field-card][draggable="true"]').forEach((el) => {
    el.removeAttribute('draggable');
  });
});

document.addEventListener('dragstart', (event) => {
  const card = (event.target as HTMLElement | null)?.closest<HTMLElement>('[data-field-card]');
  if (!card) return;
  if (card.getAttribute('draggable') !== 'true') {
    event.preventDefault();
    return;
  }
  const formId = Number(card.dataset.formId ?? 0);
  const idx = Number(card.dataset.idx ?? -1);
  if (!formId || idx < 0) return;
  draggingFieldInfo = { formId, idx };
  if (event.dataTransfer) {
    event.dataTransfer.effectAllowed = 'move';
    event.dataTransfer.setData('text/plain', String(idx));
  }
  requestAnimationFrame(() => {
    card.classList.add('opacity-60');
  });
});

document.addEventListener('dragover', (event) => {
  if (!draggingFieldInfo) return;
  const card = (event.target as HTMLElement | null)?.closest<HTMLElement>('[data-field-card]');
  if (!card) return;
  if (Number(card.dataset.formId ?? 0) !== draggingFieldInfo.formId) return;
  event.preventDefault();
  if (event.dataTransfer) {
    event.dataTransfer.dropEffect = 'move';
  }
  document.querySelectorAll<HTMLElement>('[data-field-card]').forEach((el) => {
    if (el !== card) el.classList.remove('ring-2', 'ring-blue-500', 'border-blue-400');
  });
  if (Number(card.dataset.idx ?? -1) !== draggingFieldInfo.idx) {
    card.classList.add('ring-2', 'ring-blue-500', 'border-blue-400');
  }
});

document.addEventListener('dragleave', (event) => {
  if (!draggingFieldInfo) return;
  const card = (event.target as HTMLElement | null)?.closest<HTMLElement>('[data-field-card]');
  if (!card) return;
  const related = event.relatedTarget as Node | null;
  if (!related || !card.contains(related)) {
    card.classList.remove('ring-2', 'ring-blue-500', 'border-blue-400');
  }
});

document.addEventListener('drop', (event) => {
  if (!draggingFieldInfo) return;
  const card = (event.target as HTMLElement | null)?.closest<HTMLElement>('[data-field-card]');
  if (!card) return;
  const targetFormId = Number(card.dataset.formId ?? 0);
  const targetIdx = Number(card.dataset.idx ?? -1);
  if (targetFormId !== draggingFieldInfo.formId || targetIdx < 0) return;
  event.preventDefault();

  const sourceIdx = draggingFieldInfo.idx;
  const form = appData.forms.find((x) => x.id === targetFormId);
  draggingFieldInfo = null;
  clearFieldDragHighlights();

  if (form && sourceIdx >= 0 && sourceIdx < form.fields.length && targetIdx !== sourceIdx) {
    const [moved] = form.fields.splice(sourceIdx, 1);
    if (moved) {
      form.fields.splice(targetIdx, 0, moved);
      saveAppData(appData);
      render();
    }
  }
});

document.addEventListener('dragend', () => {
  draggingFieldInfo = null;
  clearFieldDragHighlights();
  document.querySelectorAll<HTMLElement>('[data-field-card][draggable="true"]').forEach((el) => {
    el.removeAttribute('draggable');
  });
});

render();
