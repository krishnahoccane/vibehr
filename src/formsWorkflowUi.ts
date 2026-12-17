import { AppData, getActiveRole, hasPermission } from './state.ts';
import {
  AutomationStepType,
  AutomationWorkflowStep,
  CONDITION_OPERATOR_LABELS,
  ConditionOperator,
  EntryWorkflowStatus,
  FORM_FIELD_WIDTH_OPTIONS,
  FormAttachmentMeta,
  FormConfirmationRule,
  FormEntryRecord,
  FormFieldDef,
  FormNotificationRule,
  HrmsFormRecord,
  IncomingWebhookConfig,
  STEP_HIGHLIGHT_LABELS,
  STEP_TYPE_LABELS,
  StepHighlight,
  WorkflowActivityRecord,
  evaluateConditionRule,
  getFieldColSpanClass,
  getSafeAllowedExtensions,
  interpolateMergeTags,
  mapIncomingWebhookPayload,
  normalizeFieldWidth,
  resolveFormQueryPrefill,
} from './formsWorkflowData.ts';

export interface PreviewAttachmentItem {
  key: string;
  label: string;
  required: boolean;
  hasFile: boolean;
  filename: string;
  sizeLabel: string;
  mimeType: string;
  meta: FormAttachmentMeta | null;
}

export function resolvePreviewEntryAttachments(
  form: HrmsFormRecord | undefined,
  entry: FormEntryRecord
): PreviewAttachmentItem[] {
  const items: PreviewAttachmentItem[] = [];
  const seen = new Set<string>();
  const attachmentsMap = entry.attachments ?? {};

  const pushItem = (key: string, label: string, required: boolean) => {
    seen.add(key);
    const meta = attachmentsMap[key] ?? null;
    const rawVal = (entry.data[key] ?? '').trim();
    const hasFile = Boolean(meta?.name || rawVal);
    const fallbackName = rawVal.replace(/\s*\(\d+\s*(?:KB|MB)\)\s*$/i, '').trim() || rawVal;
    const sizeMatch = rawVal.match(/\((\d+(?:\.\d+)?\s*(?:KB|MB))\)/i);
    items.push({
      key,
      label,
      required,
      hasFile,
      filename: meta?.name || fallbackName,
      sizeLabel: meta?.sizeLabel || (sizeMatch ? sizeMatch[1] : ''),
      mimeType: meta?.mimeType || '',
      meta,
    });
  };

  (form?.fields ?? []).forEach((f) => {
    if (f.type === 'file' || Boolean(attachmentsMap[f.key])) {
      pushItem(f.key, f.label || f.key, Boolean(f.required));
    }
  });

  Object.keys(attachmentsMap).forEach((k) => {
    if (!seen.has(k)) {
      pushItem(k, k.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase()), false);
    }
  });

  return items;
}

export type FormSettingsTab = 'submission' | 'confirmations' | 'notifications' | 'workflow' | 'webhooks';
export type WorkflowDashTab = 'inbox' | 'submit' | 'status' | 'activity' | 'reports';

export interface FormConfirmationResult {
  formName: string;
  entryCode: string;
  entryId: number;
  name: string;
  type: 'text' | 'page' | 'redirect';
  message: string;
  redirectUrl: string;
  disableAutoFormat: boolean;
}

export interface WorkflowStatusFilters {
  formId: string;
  status: string;
  showSubmitter: boolean;
  showLastUpdated: boolean;
}

function esc(value: unknown): string {
  return String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

function nowStamp(): string {
  const d = new Date();
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}`;
}

function addDays(days: number | null): string | null {
  if (!days || days <= 0) return null;
  const d = new Date(Date.now() + days * 86400000);
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
}

function nextId(items: { id: number }[]): number {
  return items.reduce((max, item) => Math.max(max, item.id), 0) + 1;
}

function logActivity(
  data: AppData,
  entry: FormEntryRecord,
  formName: string,
  stepName: string,
  eventType: string,
  actorName: string,
  status: WorkflowActivityRecord['status'],
  notes: string
): void {
  data.workflowActivities.unshift({
    id: nextId(data.workflowActivities),
    entryId: entry.id,
    entryCode: entry.entryCode,
    formName,
    stepName,
    eventType,
    actorName,
    status,
    notes,
    timestamp: nowStamp(),
  });
}

function resolveStepIndex(steps: AutomationWorkflowStep[], ref: string, currentIndex: number): number | null {
  if (!ref || ref === 'next') {
    const next = currentIndex + 1;
    return next < steps.length ? next : null;
  }
  if (ref === 'complete') return null;
  const idx = steps.findIndex((s) => s.id === ref);
  return idx >= 0 ? idx : null;
}

export function resolveFormConfirmation(
  data: AppData,
  form: HrmsFormRecord,
  entry: FormEntryRecord
): FormConfirmationResult {
  const activeRules = form.confirmations.filter((c) => c.isActive);
  let matched: FormConfirmationRule | undefined = activeRules.find(
    (c) => !c.isDefault && c.condition.enabled && evaluateConditionRule(c.condition, entry.data)
  );
  if (!matched) {
    matched = activeRules.find((c) => c.isDefault) ?? activeRules[0];
  }
  const company = data.settings.companyName || 'Your Company';
  if (!matched) {
    return {
      formName: form.name,
      entryCode: entry.entryCode,
      entryId: entry.id,
      name: 'Default Confirmation',
      type: 'text',
      message: `Thank you! Your submission (${entry.entryCode}) has been recorded.`,
      redirectUrl: '',
      disableAutoFormat: false,
    };
  }
  const query = matched.queryString
    ? interpolateMergeTags(matched.queryString, entry, form.name, company)
    : '';
  const baseUrl = matched.type === 'page' ? matched.pageRoute : matched.redirectUrl;
  const finalUrl = baseUrl ? `${baseUrl}${query ? (baseUrl.includes('?') ? '&' : '?') + query : ''}` : '';
  return {
    formName: form.name,
    entryCode: entry.entryCode,
    entryId: entry.id,
    name: matched.name,
    type: matched.type,
    message: interpolateMergeTags(matched.message || 'Submission received.', entry, form.name, company),
    redirectUrl: finalUrl,
    disableAutoFormat: matched.disableAutoFormat,
  };
}

export function advancePreviewWorkflow(
  data: AppData,
  form: HrmsFormRecord,
  entry: FormEntryRecord,
  startIndex: number,
  actorName: string
): void {
  const company = data.settings.companyName || 'Your Company';
  const steps = form.workflow.steps;
  if (!form.workflow.isActive || steps.length === 0) {
    entry.workflowStatus = 'completed';
    entry.currentStepId = null;
    entry.currentStepName = null;
    entry.currentStepType = null;
    entry.assignedRoles = [];
    entry.dueDate = null;
    entry.completedAt = nowStamp();
    entry.updatedAt = nowStamp();
    return;
  }

  let idx: number | null = startIndex;
  let guard = 0;

  while (idx !== null && idx >= 0 && idx < steps.length && guard < 25) {
    guard++;
    const step = steps[idx];
    if (!step.isActive) {
      idx = idx + 1 < steps.length ? idx + 1 : null;
      continue;
    }
    if (!evaluateConditionRule(step.condition, entry.data)) {
      logActivity(
        data,
        entry,
        form.name,
        step.name,
        'step_skipped',
        'Workflow Engine',
        'info',
        `Condition not met (${step.condition.field} ${step.condition.operator} "${step.condition.value}"). Step skipped.`
      );
      idx = idx + 1 < steps.length ? idx + 1 : null;
      continue;
    }

    // Human-interactive pause steps
    if (step.type === 'approval' || step.type === 'user_input' || step.type === 'form_submission') {
      entry.currentStepId = step.id;
      entry.currentStepName = step.name;
      entry.currentStepType = step.type;
      entry.assignedRoles = step.assigneeRoles.length > 0 ? [...step.assigneeRoles] : ['hr-manager'];
      entry.dueDate = addDays(step.dueDays);
      entry.updatedAt = nowStamp();
      entry.workflowStatus =
        step.type === 'approval'
          ? 'pending_approval'
          : step.type === 'user_input'
            ? 'pending_input'
            : 'waiting_form';

      const scheduleNote =
        step.schedule.enabled && step.schedule.delayValue > 0
          ? ` (Scheduled delay: ${step.schedule.delayValue} ${step.schedule.delayUnit})`
          : '';
      logActivity(
        data,
        entry,
        form.name,
        step.name,
        'step_started',
        actorName,
        'info',
        `Assigned to roles: ${entry.assignedRoles.join(', ')}.${scheduleNote}${
          step.sendEmailNotification ? ' Task email notification queued.' : ''
        }`
      );
      return;
    }

    // External callback pause step: Incoming Webhook (Wait & Resume)
    if (step.type === 'incoming_webhook') {
      entry.currentStepId = step.id;
      entry.currentStepName = step.name;
      entry.currentStepType = step.type;
      entry.assignedRoles = ['super-admin', 'hr-manager'];
      entry.dueDate = addDays(step.dueDays);
      entry.updatedAt = nowStamp();
      entry.workflowStatus = 'waiting_webhook';
      logActivity(
        data,
        entry,
        form.name,
        step.name,
        'step_started',
        actorName,
        'info',
        `Workflow paused awaiting Incoming Webhook POST at /api/webhooks/entries/${entry.entryCode}/steps/${step.id}.`
      );
      return;
    }

    // Automated steps
    if (step.type === 'notification') {
      const subj = interpolateMergeTags(step.subject || step.name, entry, form.name, company);
      const target =
        step.sendToType === 'email'
          ? step.sendToEmail
          : step.sendToType === 'field'
            ? entry.data[step.sendToField] || `{${step.sendToField}}`
            : `Role: ${step.sendToRole}`;
      logActivity(
        data,
        entry,
        form.name,
        step.name,
        'notification_sent',
        'Workflow Engine',
        'success',
        `Automated email "${subj}" dispatched to ${target || 'recipient'}${step.cc ? ` (CC: ${step.cc})` : ''}.`
      );
    } else if (step.type === 'outgoing_webhook') {
      logActivity(
        data,
        entry,
        form.name,
        step.name,
        'webhook_sent',
        'Workflow Engine',
        'success',
        `Webhook ${step.httpMethod} ${step.requestUrl || '(configured endpoint)'} [${step.authType.toUpperCase()}] dispatched with mapped payload (HTTP 200 simulated).`
      );
    } else if (step.type === 'update_status') {
      entry.data.workflow_stage_status = step.targetStatus || 'updated';
      logActivity(
        data,
        entry,
        form.name,
        step.name,
        'status_updated',
        'Workflow Engine',
        'success',
        `Entry status marker updated to "${step.targetStatus || 'updated'}".`
      );
    } else if (step.type === 'create_user') {
      logActivity(
        data,
        entry,
        form.name,
        step.name,
        'user_created',
        'Workflow Engine',
        'success',
        `Employee account provisioned for ${entry.submitterEmail || entry.submitterName} with role "${step.targetRoleSlug || 'interviewer'}".`
      );
    } else if (step.type === 'update_user') {
      logActivity(
        data,
        entry,
        form.name,
        step.name,
        'user_updated',
        'Workflow Engine',
        'success',
        `Existing user profile updated for ${entry.submitterEmail || entry.submitterName} (role "${step.targetRoleSlug || 'hr-manager'}").`
      );
    } else {
      logActivity(
        data,
        entry,
        form.name,
        step.name,
        'custom_action_executed',
        'Workflow Engine',
        'success',
        `Custom action "${step.name}" executed successfully.`
      );
    }

    idx = resolveStepIndex(steps, step.nextStep, idx);
  }

  // Reached end of workflow
  entry.workflowStatus = 'completed';
  entry.currentStepId = null;
  entry.currentStepName = null;
  entry.currentStepType = null;
  entry.assignedRoles = [];
  entry.dueDate = null;
  entry.completedAt = nowStamp();
  entry.updatedAt = nowStamp();

  // Fire workflow_completed notifications
  form.notifications
    .filter((n) => n.isActive && n.event === 'workflow_completed' && evaluateConditionRule(n.condition, entry.data))
    .forEach((n) => {
      const subj = interpolateMergeTags(n.subject, entry, form.name, company);
      logActivity(
        data,
        entry,
        form.name,
        'Workflow Completed',
        'notification_sent',
        'Workflow Engine',
        'success',
        `Completion email "${n.name}" (${subj}) sent.`
      );
    });

  logActivity(
    data,
    entry,
    form.name,
    'Workflow Completed',
    'workflow_completed',
    'Workflow Engine',
    'success',
    'All configured workflow steps finished.'
  );
}

export function executePreviewFormSubmission(
  data: AppData,
  form: HrmsFormRecord,
  submittedData: Record<string, string>,
  actorName: string,
  parentEntryId: number | null = null,
  attachments: Record<string, FormAttachmentMeta> = {}
): { entry: FormEntryRecord; confirmation: FormConfirmationResult } {
  const company = data.settings.companyName || 'Your Company';
  const entryId = nextId(data.formEntries);
  const rand = Math.floor(10000 + Math.random() * 89999);
  const entry: FormEntryRecord = {
    id: entryId,
    entryCode: `WF-${new Date().getFullYear()}-${rand}`,
    formId: form.id,
    parentEntryId,
    submitterName:
      submittedData.full_name ||
      submittedData.employee_name ||
      submittedData.name ||
      actorName,
    submitterEmail:
      submittedData.email ||
      submittedData.employee_email ||
      'submitter@company.com',
    data: { ...submittedData },
    attachments: { ...attachments },
    workflowStatus: 'in_progress',
    currentStepId: null,
    currentStepName: null,
    currentStepType: null,
    assignedRoles: [],
    dueDate: null,
    createdAt: nowStamp(),
    updatedAt: nowStamp(),
    completedAt: null,
  };

  data.formEntries.unshift(entry);

  logActivity(
    data,
    entry,
    form.name,
    'Form Submitted',
    'form_submitted',
    actorName,
    'info',
    `New submission ${entry.entryCode} created for "${form.name}".`
  );

  // Dispatch matching form_submitted notifications
  form.notifications
    .filter((n) => n.isActive && n.event === 'form_submitted' && evaluateConditionRule(n.condition, entry.data))
    .forEach((n) => {
      const subj = interpolateMergeTags(n.subject, entry, form.name, company);
      const target =
        n.sendToType === 'email'
          ? n.sendToEmail
          : n.sendToType === 'field'
            ? entry.data[n.sendToField] || `{${n.sendToField}}`
            : `Role: ${n.sendToRole}`;
      logActivity(
        data,
        entry,
        form.name,
        n.name,
        'notification_sent',
        'Workflow Engine',
        'success',
        `Notification "${n.name}" sent to ${target || 'recipient'} — Subject: "${subj}".`
      );
    });

  // Start workflow
  advancePreviewWorkflow(data, form, entry, 0, actorName);

  // If this form was linked via Form Connector to a parent entry, resume parent workflow!
  if (parentEntryId) {
    const parentEntry = data.formEntries.find((e) => e.id === parentEntryId);
    const parentForm = parentEntry ? data.forms.find((f) => f.id === parentEntry.formId) : undefined;
    if (parentEntry && parentForm && parentEntry.workflowStatus === 'waiting_form') {
      const currentIdx = parentForm.workflow.steps.findIndex((s) => s.id === parentEntry.currentStepId);
      const currentStep = currentIdx >= 0 ? parentForm.workflow.steps[currentIdx] : undefined;
      logActivity(
        data,
        parentEntry,
        parentForm.name,
        currentStep?.name || 'Form Connector',
        'linked_form_submitted',
        actorName,
        'success',
        `Linked form "${form.name}" submitted (${entry.entryCode}). Resuming parent workflow.`
      );
      if (currentStep) {
        const nextIdx = resolveStepIndex(parentForm.workflow.steps, currentStep.nextStep, currentIdx);
        if (nextIdx !== null) {
          advancePreviewWorkflow(data, parentForm, parentEntry, nextIdx, actorName);
        } else {
          parentEntry.workflowStatus = 'completed';
          parentEntry.currentStepId = null;
          parentEntry.currentStepName = null;
          parentEntry.currentStepType = null;
          parentEntry.assignedRoles = [];
          parentEntry.completedAt = nowStamp();
          parentEntry.updatedAt = nowStamp();
        }
      }
    }
  }

  const confirmation = resolveFormConfirmation(data, form, entry);
  return { entry, confirmation };
}

export function processPreviewApproval(
  data: AppData,
  entry: FormEntryRecord,
  decision: 'approved' | 'rejected',
  comments: string,
  editedFields: Record<string, string>,
  actorName: string,
  editedAttachments: Record<string, FormAttachmentMeta> = {}
): string {
  const form = data.forms.find((f) => f.id === entry.formId);
  if (!form || !entry.currentStepId) return 'Workflow step is no longer active.';
  const idx = form.workflow.steps.findIndex((s) => s.id === entry.currentStepId);
  const step = idx >= 0 ? form.workflow.steps[idx] : undefined;
  if (!step) return 'Current workflow step not found.';

  Object.entries(editedFields).forEach(([k, v]) => {
    entry.data[k] = v;
  });
  if (Object.keys(editedAttachments).length > 0) {
    entry.attachments = { ...(entry.attachments ?? {}), ...editedAttachments };
  }
  entry.updatedAt = nowStamp();

  const company = data.settings.companyName || 'Your Company';
  const noteText = comments.trim()
    ? `${decision === 'approved' ? 'Approved' : 'Rejected'} — "${comments.trim()}"`
    : `${decision === 'approved' ? 'Approved' : 'Rejected'} without comments.`;

  logActivity(
    data,
    entry,
    form.name,
    step.name,
    decision === 'approved' ? 'step_approved' : 'step_rejected',
    actorName,
    decision === 'approved' ? 'success' : 'error',
    noteText
  );

  const routing = decision === 'approved' ? step.approvalRouting : step.rejectionRouting;
  if (decision === 'rejected' && (!routing || routing === 'complete')) {
    entry.workflowStatus = 'rejected';
    entry.currentStepId = null;
    entry.currentStepName = null;
    entry.currentStepType = null;
    entry.assignedRoles = [];
    entry.dueDate = null;
    entry.completedAt = nowStamp();
    return interpolateMergeTags(
      step.rejectionConfirmation || 'Submission has been rejected.',
      entry,
      form.name,
      company
    );
  }

  const nextIdx = resolveStepIndex(form.workflow.steps, routing || step.nextStep, idx);
  if (nextIdx !== null) {
    advancePreviewWorkflow(data, form, entry, nextIdx, actorName);
  } else {
    entry.workflowStatus = decision === 'rejected' ? 'rejected' : 'completed';
    entry.currentStepId = null;
    entry.currentStepName = null;
    entry.currentStepType = null;
    entry.assignedRoles = [];
    entry.dueDate = null;
    entry.completedAt = nowStamp();
  }

  return interpolateMergeTags(
    decision === 'approved'
      ? step.approvalConfirmation || 'Step approved and routed.'
      : step.rejectionConfirmation || 'Step rejected and routed.',
    entry,
    form.name,
    company
  );
}

export function processPreviewUserInput(
  data: AppData,
  entry: FormEntryRecord,
  editedFields: Record<string, string>,
  note: string,
  actorName: string,
  editedAttachments: Record<string, FormAttachmentMeta> = {}
): string {
  const form = data.forms.find((f) => f.id === entry.formId);
  if (!form || !entry.currentStepId) return 'Workflow step is no longer active.';
  const idx = form.workflow.steps.findIndex((s) => s.id === entry.currentStepId);
  const step = idx >= 0 ? form.workflow.steps[idx] : undefined;
  if (!step) return 'Current workflow step not found.';

  Object.entries(editedFields).forEach(([k, v]) => {
    entry.data[k] = v;
  });
  if (Object.keys(editedAttachments).length > 0) {
    entry.attachments = { ...(entry.attachments ?? {}), ...editedAttachments };
  }
  entry.updatedAt = nowStamp();

  const updatedKeys = Object.keys(editedFields);
  logActivity(
    data,
    entry,
    form.name,
    step.name,
    'user_input_saved',
    actorName,
    'success',
    `Updated ${updatedKeys.length} field(s)${note.trim() ? `: "${note.trim()}"` : '.'}`
  );

  const nextIdx = resolveStepIndex(form.workflow.steps, step.nextStep, idx);
  if (nextIdx !== null) {
    advancePreviewWorkflow(data, form, entry, nextIdx, actorName);
  } else {
    entry.workflowStatus = 'completed';
    entry.currentStepId = null;
    entry.currentStepName = null;
    entry.currentStepType = null;
    entry.assignedRoles = [];
    entry.dueDate = null;
    entry.completedAt = nowStamp();
  }

  const company = data.settings.companyName || 'Your Company';
  return interpolateMergeTags(
    step.confirmationMessage || 'User input saved and workflow continued.',
    entry,
    form.name,
    company
  );
}

export function restartPreviewWorkflow(data: AppData, entry: FormEntryRecord, actorName: string): void {
  const form = data.forms.find((f) => f.id === entry.formId);
  if (!form) return;
  entry.workflowStatus = 'in_progress';
  entry.completedAt = null;
  entry.currentStepId = null;
  entry.currentStepName = null;
  entry.currentStepType = null;
  entry.assignedRoles = [];
  entry.updatedAt = nowStamp();
  logActivity(
    data,
    entry,
    form.name,
    'Workflow Restarted',
    'workflow_restarted',
    actorName,
    'warning',
    `Workflow restarted from Step 1 by ${actorName}.`
  );
  advancePreviewWorkflow(data, form, entry, 0, actorName);
}

export function parseIncomingRawPayload(
  rawText: string,
  format: 'json' | 'form-urlencoded' | 'multipart'
): { ok: boolean; payload: Record<string, unknown>; error?: string } {
  const trimmed = rawText.trim();
  if (!trimmed) return { ok: true, payload: {} };
  if (format === 'json') {
    try {
      const parsed = JSON.parse(trimmed);
      if (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) {
        return { ok: true, payload: parsed as Record<string, unknown> };
      }
      return { ok: false, payload: {}, error: 'JSON payload must be an object (e.g. {"candidate": {"email": "..."}}).' };
    } catch {
      return { ok: false, payload: {}, error: 'Invalid JSON syntax in webhook payload.' };
    }
  }
  const out: Record<string, unknown> = {};
  if (trimmed.includes('&') && !trimmed.includes('\n')) {
    const params = new URLSearchParams(trimmed);
    params.forEach((v, k) => {
      if (out[k] !== undefined) {
        out[k] = Array.isArray(out[k]) ? [...(out[k] as string[]), v] : [String(out[k]), v];
      } else {
        out[k] = v;
      }
    });
  } else {
    trimmed.split('\n').forEach((line) => {
      const idx = line.indexOf('=');
      if (idx > 0) {
        const k = line.slice(0, idx).trim();
        const v = line.slice(idx + 1).trim();
        if (k) out[k] = v;
      }
    });
  }
  return { ok: true, payload: out };
}

export function triggerPreviewIncomingWebhookCreate(
  data: AppData,
  form: HrmsFormRecord,
  webhook: IncomingWebhookConfig,
  payload: Record<string, unknown>,
  format: 'json' | 'form-urlencoded' | 'multipart',
  providedKey: string,
  providedSecret: string
): { ok: boolean; status: number; entry?: FormEntryRecord; error?: string; errors?: string[] } {
  if (!webhook.isActive) {
    return { ok: false, status: 403, error: 'Incoming webhook is currently disabled.' };
  }
  if (webhook.apiKey && providedKey.trim() !== webhook.apiKey) {
    return { ok: false, status: 401, error: 'Unauthorized: X-Webhook-Key does not match configured API Key.' };
  }
  if (webhook.apiSecret && providedSecret.trim() !== webhook.apiSecret) {
    return { ok: false, status: 401, error: 'Unauthorized: X-Webhook-Secret does not match configured API Secret.' };
  }

  const mapped = mapIncomingWebhookPayload(form, payload, webhook.fieldMapping, webhook.validateRules, true);
  if (!mapped.ok) {
    return { ok: false, status: 422, error: mapped.errors.join(' '), errors: mapped.errors };
  }

  const { entry } = executePreviewFormSubmission(
    data,
    form,
    mapped.data,
    `Incoming Webhook (${webhook.name})`
  );

  logActivity(
    data,
    entry,
    form.name,
    webhook.name,
    'incoming_webhook_entry',
    `External API (${webhook.apiVersion.toUpperCase()})`,
    'success',
    `Entry created via Incoming Webhook (${format}). Mapped ${Object.keys(mapped.data).length} sanitized field(s).`
  );

  return { ok: true, status: 201, entry };
}

export function resumePreviewIncomingWebhookStep(
  data: AppData,
  entry: FormEntryRecord,
  payload: Record<string, unknown>,
  format: 'json' | 'form-urlencoded' | 'multipart',
  actorName: string,
  providedKey?: string,
  providedSecret?: string
): { ok: boolean; message: string; updatedCount: number } {
  const form = data.forms.find((f) => f.id === entry.formId);
  if (!form || !entry.currentStepId) {
    return { ok: false, message: 'Workflow step is no longer active.', updatedCount: 0 };
  }
  const idx = form.workflow.steps.findIndex((s) => s.id === entry.currentStepId);
  const step = idx >= 0 ? form.workflow.steps[idx] : undefined;
  if (!step || step.type !== 'incoming_webhook') {
    return { ok: false, message: 'Entry is not waiting on an Incoming Webhook step.', updatedCount: 0 };
  }
  if (providedKey !== undefined && step.apiKey && providedKey.trim() !== step.apiKey) {
    return { ok: false, message: '401 Unauthorized: API Key mismatch.', updatedCount: 0 };
  }
  if (providedSecret !== undefined && step.apiSecret && providedSecret.trim() !== step.apiSecret) {
    return { ok: false, message: '401 Unauthorized: API Secret mismatch.', updatedCount: 0 };
  }

  const mapped = mapIncomingWebhookPayload(form, payload, step.fieldMapping, step.validateRules, false);
  if (!mapped.ok) {
    return { ok: false, message: `422 Validation failed: ${mapped.errors.join(' ')}`, updatedCount: 0 };
  }

  const updatedKeys = Object.keys(mapped.data);
  updatedKeys.forEach((k) => {
    entry.data[k] = mapped.data[k];
  });
  entry.updatedAt = nowStamp();

  logActivity(
    data,
    entry,
    form.name,
    step.name,
    'incoming_webhook_received',
    actorName,
    'success',
    `Incoming Webhook (${format}) verified & processed. Updated ${updatedKeys.length} field(s); resuming workflow.`
  );

  const nextIdx = resolveStepIndex(form.workflow.steps, step.nextStep, idx);
  if (nextIdx !== null) {
    advancePreviewWorkflow(data, form, entry, nextIdx, actorName);
  } else {
    entry.workflowStatus = 'completed';
    entry.currentStepId = null;
    entry.currentStepName = null;
    entry.currentStepType = null;
    entry.assignedRoles = [];
    entry.dueDate = null;
    entry.completedAt = nowStamp();
  }

  return {
    ok: true,
    message: `Incoming webhook delivered (${updatedKeys.length} field(s) updated) and workflow resumed.`,
    updatedCount: updatedKeys.length,
  };
}

function statusBadge(status: EntryWorkflowStatus): string {
  const map: Record<EntryWorkflowStatus, { label: string; cls: string }> = {
    in_progress: { label: 'In Progress', cls: 'bg-sky-50 text-sky-700 border-sky-200' },
    pending_approval: { label: 'Pending Approval', cls: 'bg-amber-50 text-amber-700 border-amber-200' },
    pending_input: { label: 'User Input Needed', cls: 'bg-indigo-50 text-indigo-700 border-indigo-200' },
    waiting_form: { label: 'Waiting Linked Form', cls: 'bg-violet-50 text-violet-700 border-violet-200' },
    waiting_webhook: { label: 'Waiting Incoming Webhook', cls: 'bg-teal-50 text-teal-700 border-teal-200' },
    completed: { label: 'Completed', cls: 'bg-emerald-50 text-emerald-700 border-emerald-200' },
    rejected: { label: 'Rejected', cls: 'bg-rose-50 text-rose-700 border-rose-200' },
    expired: { label: 'Expired', cls: 'bg-slate-100 text-slate-600 border-slate-200' },
  };
  const meta = map[status] || map.in_progress;
  return `<span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold border ${meta.cls}">${meta.label}</span>`;
}

function highlightBorderClass(h: StepHighlight): string {
  switch (h) {
    case 'blue':
      return 'border-l-4 border-l-blue-500';
    case 'emerald':
      return 'border-l-4 border-l-emerald-500';
    case 'amber':
      return 'border-l-4 border-l-amber-500';
    case 'rose':
      return 'border-l-4 border-l-rose-500';
    case 'violet':
      return 'border-l-4 border-l-violet-500';
    case 'slate':
      return 'border-l-4 border-l-slate-500';
    default:
      return '';
  }
}

export function renderFormsIndexView(data: AppData, showCreateModal: boolean): string {
  const canManage = hasPermission(data, 'forms.manage');
  const totalSteps = data.forms.reduce((s, f) => s + f.workflow.steps.length, 0);
  const totalRules = data.forms.reduce((s, f) => s + f.confirmations.length + f.notifications.length, 0);

  return `
    <div class="space-y-6">
      <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
          <h1 class="text-2xl font-bold text-slate-900">Forms & Post-Submission Automation</h1>
          <p class="text-sm text-slate-500 mt-1">
            Configure each form in three clear modules: <strong>Submission Settings & Fields</strong>, <strong>Confirmations & Notifications</strong>, and <strong>Multi-Step Workflows</strong>.
          </p>
        </div>
        <div class="flex items-center gap-2">
          <button type="button" data-action="go-view" data-view="workflows_dashboard"
            class="px-3.5 py-2 rounded-lg border border-slate-300 bg-white text-slate-700 text-sm font-semibold hover:bg-slate-50">
            Open Workflow Dashboard
          </button>
          ${
            canManage
              ? `<button type="button" data-action="toggle-create-form"
                  class="px-4 py-2 rounded-lg brand-btn-primary text-sm font-semibold shadow-sm">
                  + New Form
                </button>`
              : ''
          }
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white rounded-xl border border-slate-200 p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Configured Forms</p>
          <p class="text-2xl font-bold text-slate-900 mt-1">${data.forms.length}</p>
          <p class="text-xs text-slate-500 mt-0.5">${data.forms.filter((f) => f.status === 'active').length} active</p>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">After-Submit Rules</p>
          <p class="text-2xl font-bold text-slate-900 mt-1">${totalRules}</p>
          <p class="text-xs text-slate-500 mt-0.5">Confirmations & notifications</p>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Workflow Steps</p>
          <p class="text-2xl font-bold text-slate-900 mt-1">${totalSteps}</p>
          <p class="text-xs text-slate-500 mt-0.5">Approvals, inputs, webhooks & connectors</p>
        </div>
        <div class="bg-white rounded-xl border border-slate-200 p-4">
          <p class="text-xs font-semibold uppercase tracking-wider text-slate-500">Total Entries</p>
          <p class="text-2xl font-bold text-slate-900 mt-1">${data.formEntries.length}</p>
          <p class="text-xs text-slate-500 mt-0.5">${data.formEntries.filter((e) => ['pending_approval', 'pending_input', 'waiting_form', 'waiting_webhook'].includes(e.workflowStatus)).length} active in inbox</p>
        </div>
      </div>

      ${
        showCreateModal && canManage
          ? `
        <form id="create-hrms-form" class="bg-white rounded-xl border-2 border-blue-200 p-5 shadow-sm space-y-4">
          <div class="flex items-center justify-between">
            <h2 class="text-base font-bold text-slate-900">Create New HRMS Form</h2>
            <button type="button" data-action="toggle-create-form" class="text-xs font-semibold text-slate-500 hover:text-slate-800">Cancel</button>
          </div>
          <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
              <label class="block text-xs font-semibold text-slate-700 mb-1">Form Name *</label>
              <input name="name" required placeholder="e.g., Asset Requisition Form" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg" />
            </div>
            <div>
              <label class="block text-xs font-semibold text-slate-700 mb-1">Category</label>
              <select name="category" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg">
                <option value="hr_request">HR Request</option>
                <option value="recruitment">Recruitment</option>
                <option value="onboarding">Onboarding</option>
                <option value="custom">Custom</option>
              </select>
            </div>
            <div>
              <label class="block text-xs font-semibold text-slate-700 mb-1">Submit Button Label</label>
              <input name="submitButtonLabel" value="Submit Form" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg" />
            </div>
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">Description</label>
            <input name="description" placeholder="Brief purpose of this form and its post-submission workflow" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg" />
          </div>
          <div class="flex justify-end gap-2">
            <button type="button" data-action="toggle-create-form" class="px-3 py-2 text-xs font-semibold text-slate-600">Cancel</button>
            <button type="submit" class="px-4 py-2 rounded-lg brand-btn-primary text-xs font-semibold">Create & Open Builder</button>
          </div>
        </form>
      `
          : ''
      }

      <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        ${data.forms
          .map((form) => {
            const entriesCount = data.formEntries.filter((e) => e.formId === form.id).length;
            return `
            <div class="bg-white rounded-xl border border-slate-200 p-5 flex flex-col justify-between gap-4 hover:border-slate-300 transition">
              <div>
                <div class="flex items-start justify-between gap-3">
                  <div>
                    <div class="flex items-center gap-2 flex-wrap">
                      <h3 class="text-base font-bold text-slate-900">${esc(form.name)}</h3>
                      <span class="px-2 py-0.5 rounded text-[11px] font-semibold ${
                        form.status === 'active'
                          ? 'bg-emerald-50 text-emerald-700 border border-emerald-200'
                          : 'bg-slate-100 text-slate-600 border border-slate-200'
                      }">${form.status === 'active' ? 'Active' : 'Inactive'}</span>
                      ${form.isSystem ? '<span class="px-2 py-0.5 rounded text-[10px] font-semibold bg-blue-50 text-blue-700">Core HRMS</span>' : ''}
                    </div>
                    <p class="text-xs text-slate-500 mt-1">${esc(form.description || 'No description')}</p>
                    <p class="text-[11px] font-mono text-slate-400 mt-1">/forms/${esc(form.slug)}</p>
                  </div>
                </div>

                <div class="grid grid-cols-4 gap-2 mt-4 pt-3 border-t border-slate-100 text-center">
                  <div class="bg-slate-50 rounded-lg p-2">
                    <div class="text-sm font-bold text-slate-800">${form.fields.length}</div>
                    <div class="text-[10px] text-slate-500">Fields</div>
                  </div>
                  <div class="bg-slate-50 rounded-lg p-2">
                    <div class="text-sm font-bold text-slate-800">${form.confirmations.length}</div>
                    <div class="text-[10px] text-slate-500">Confirmations</div>
                  </div>
                  <div class="bg-slate-50 rounded-lg p-2">
                    <div class="text-sm font-bold text-slate-800">${form.notifications.length}</div>
                    <div class="text-[10px] text-slate-500">Notifications</div>
                  </div>
                  <div class="bg-slate-50 rounded-lg p-2">
                    <div class="text-sm font-bold text-slate-800">${form.workflow.steps.length}</div>
                    <div class="text-[10px] text-slate-500">WF Steps</div>
                  </div>
                </div>
              </div>

              <div class="flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-slate-100">
                <span class="text-xs text-slate-500">${entriesCount} submission${entriesCount === 1 ? '' : 's'}</span>
                <div class="flex flex-wrap items-center gap-1.5">
                  <button type="button" data-action="open-form-submit" data-form-id="${form.id}"
                    class="px-2.5 py-1.5 rounded-lg border border-slate-300 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                    Live Submit
                  </button>
                  <button type="button" data-action="open-form-settings" data-form-id="${form.id}" data-tab="confirmations"
                    class="px-2.5 py-1.5 rounded-lg border border-slate-300 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                    Confirmations & Emails
                  </button>
                  <button type="button" data-action="open-form-settings" data-form-id="${form.id}" data-tab="workflow"
                    class="px-3 py-1.5 rounded-lg brand-btn-primary text-xs font-semibold">
                    Workflow Builder
                  </button>
                </div>
              </div>
            </div>
          `;
          })
          .join('')}
      </div>
    </div>
  `;
}

export function renderFormSettingsView(
  data: AppData,
  formId: number,
  activeTab: FormSettingsTab
): string {
  const form = data.forms.find((f) => f.id === formId) ?? data.forms[0];
  if (!form) {
    return `<div class="bg-white p-6 rounded-xl border border-slate-200 text-sm text-slate-600">Form not found.</div>`;
  }

  const fieldKeys = form.fields.map((f) => f.key);
  const mergeTagList = ['{entry_code}', '{form_name}', '{company_name}', '{submitter_name}', ...fieldKeys.map((k) => `{${k}}`)];

  const tabs: { id: FormSettingsTab; label: string; count?: number }[] = [
    { id: 'submission', label: '1. Form & Submission Settings', count: form.fields.length },
    { id: 'confirmations', label: '2A. Confirmations', count: form.confirmations.length },
    { id: 'notifications', label: '2B. Notifications', count: form.notifications.length },
    { id: 'workflow', label: '3. Workflow Automation', count: form.workflow.steps.length },
    { id: 'webhooks', label: '4. Incoming Webhooks', count: form.incomingWebhooks.length },
  ];

  let bodyHtml = '';

  if (activeTab === 'submission') {
    bodyHtml = `
      <div class="space-y-6">
        <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4">
          <h2 class="text-base font-bold text-slate-900">Form Identity & Submission Rules</h2>
          <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
              <label class="block text-xs font-semibold text-slate-700 mb-1">Form Name</label>
              <input data-form-meta="name" data-form-id="${form.id}" value="${esc(form.name)}" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg" />
            </div>
            <div>
              <label class="block text-xs font-semibold text-slate-700 mb-1">Status</label>
              <select data-form-meta="status" data-form-id="${form.id}" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg">
                <option value="active" ${form.status === 'active' ? 'selected' : ''}>Active (Accepting Submissions)</option>
                <option value="inactive" ${form.status === 'inactive' ? 'selected' : ''}>Inactive</option>
              </select>
            </div>
            <div>
              <label class="block text-xs font-semibold text-slate-700 mb-1">Submit Button Label</label>
              <input data-form-sub="submitButtonLabel" data-form-id="${form.id}" value="${esc(form.submissionSettings.submitButtonLabel)}" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg" />
            </div>
          </div>
          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
              <label class="block text-xs font-semibold text-slate-700 mb-1">Description</label>
              <input data-form-meta="description" data-form-id="${form.id}" value="${esc(form.description)}" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg" />
            </div>
            <div>
              <label class="block text-xs font-semibold text-slate-700 mb-1">Maximum Entries Limit (blank = unlimited)</label>
              <input type="number" min="0" data-form-sub="maxEntries" data-form-id="${form.id}" value="${form.submissionSettings.maxEntries ?? ''}" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg" />
            </div>
          </div>
          <div class="grid grid-cols-2 md:grid-cols-5 gap-3 pt-2">
            ${[
              ['requireAuth', 'Require Login'],
              ['requireMobileOtp', 'Require Mobile OTP'],
              ['allowResubmission', 'Allow Resubmission'],
              ['savePartialEnabled', 'Save Draft / Partial'],
              ['allowQueryPrefill', 'URL Query Prefill'],
            ]
              .map(([k, label]) => {
                const checked =
                  k === 'allowQueryPrefill'
                    ? form.submissionSettings.allowQueryPrefill !== false
                    : Boolean((form.submissionSettings as Record<string, unknown>)[k]);
                return `<label class="flex items-center gap-2 text-xs font-medium text-slate-700 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 cursor-pointer">
                  <input type="checkbox" data-form-sub-bool="${k}" data-form-id="${form.id}" ${checked ? 'checked' : ''} class="rounded border-slate-300" />
                  <span>${label}</span>
                </label>`;
              })
              .join('')}
          </div>
          ${(() => {
            const samplePairs = form.fields
              .filter((fld) => fld.allowPrefill !== false && fld.type !== 'file')
              .slice(0, 3)
              .map((fld) => `${(fld.paramName || fld.key).trim() || fld.key}=${encodeURIComponent(fld.defaultValue || `sample_${fld.key}`)}`);
            const sampleQs = samplePairs.length > 0 ? `?${samplePairs.join('&')}` : `?${form.fields[0]?.key || 'field'}=value`;
            return `
              <div class="rounded-lg border border-blue-200 bg-blue-50/70 px-3.5 py-2.5 text-xs text-blue-900 flex flex-wrap items-center justify-between gap-2">
                <div>
                  <span class="font-semibold">Query String Prefill Format:</span>
                  <code class="ml-1 font-mono bg-white/80 px-1.5 py-0.5 rounded border border-blue-200">${esc(sampleQs)}</code>
                </div>
                <span class="text-[11px] text-blue-700">Matches custom <strong>URL Query Param</strong> or field key automatically.</span>
              </div>
            `;
          })()}
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
              <h2 class="text-base font-bold text-slate-900">Form Fields (${form.fields.length})</h2>
              <p class="text-xs text-slate-500">Drag fields by <span class="font-mono font-bold text-slate-700">⋮⋮</span> (or use ↑/↓) to reorder, and set each field's column width (Full, 1/2, 1/3, 1/4).</p>
            </div>
            <button type="button" data-action="add-form-field" data-form-id="${form.id}"
              class="px-3 py-1.5 rounded-lg brand-btn-primary text-xs font-semibold">
              + Add Field
            </button>
          </div>

          <div id="preview-fields-editor-list" data-form-id="${form.id}" class="space-y-2.5">
            ${form.fields
              .map((field, idx) => {
                const isMobOtp =
                  (form.slug === 'job-application' || form.category === 'recruitment') &&
                  (field.key === 'mobile_number' || field.key === 'phone' || field.type === 'phone');
                const widthVal = normalizeFieldWidth(field.width, field.type, isMobOtp);
                return `
              <div data-field-card="1" data-form-id="${form.id}" data-idx="${idx}"
                class="space-y-2.5 rounded-lg p-3 border transition-all ${field.hidden ? 'bg-amber-50/70 border-amber-200' : 'bg-slate-50 border-slate-200'}">
                <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b ${field.hidden ? 'border-amber-200/80' : 'border-slate-200/80'}">
                  <div class="flex items-center gap-2">
                    <span data-field-drag-handle="1" title="Drag to reorder field"
                      class="inline-flex items-center justify-center px-1.5 py-0.5 rounded border border-slate-300 bg-white text-slate-500 hover:text-slate-800 hover:border-slate-400 cursor-grab active:cursor-grabbing select-none text-xs font-bold leading-none">⋮⋮</span>
                    <span class="text-[11px] font-mono font-semibold text-slate-500">#${String(idx + 1).padStart(2, '0')}</span>
                    <span class="text-xs font-semibold text-slate-800">${esc(field.label)}</span>
                    <span class="text-[10px] font-semibold uppercase tracking-wide px-1.5 py-0.5 rounded bg-white border border-slate-200 text-slate-600">${widthVal === 'full' ? 'Full Width' : widthVal}</span>
                    ${field.hidden ? '<span class="text-[10px] font-semibold text-amber-800 bg-amber-100 px-1.5 py-0.5 rounded">Hidden on Frontend</span>' : ''}
                  </div>
                  <div class="flex items-center gap-2">
                    <div class="inline-flex items-center rounded border border-slate-300 bg-white overflow-hidden">
                      <button type="button" data-action="move-form-field" data-dir="up" data-form-id="${form.id}" data-idx="${idx}"
                        ${idx === 0 ? 'disabled' : ''} title="Move field up"
                        class="px-2 py-0.5 text-[11px] text-slate-600 hover:bg-slate-100 disabled:opacity-35 disabled:cursor-not-allowed">&uarr;</button>
                      <button type="button" data-action="move-form-field" data-dir="down" data-form-id="${form.id}" data-idx="${idx}"
                        ${idx === form.fields.length - 1 ? 'disabled' : ''} title="Move field down"
                        class="px-2 py-0.5 text-[11px] text-slate-600 hover:bg-slate-100 border-l border-slate-200 disabled:opacity-35 disabled:cursor-not-allowed">&darr;</button>
                    </div>
                    <label class="flex items-center gap-1 text-[11px] font-medium text-slate-700 cursor-pointer">
                      <input type="checkbox" data-field-bool="required" data-form-id="${form.id}" data-idx="${idx}" ${field.required ? 'checked' : ''} />
                      Req
                    </label>
                    <button type="button" data-action="delete-form-field" data-form-id="${form.id}" data-idx="${idx}"
                      ${form.fields.length <= 1 ? 'disabled' : ''}
                      class="text-xs font-semibold text-rose-600 hover:underline disabled:opacity-40 disabled:cursor-not-allowed">Remove</button>
                  </div>
                </div>
                <div class="grid grid-cols-12 gap-2 items-center">
                  <div class="col-span-6 md:col-span-2">
                    <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Field Key</label>
                    <input data-field-edit="key" data-form-id="${form.id}" data-idx="${idx}" value="${esc(field.key)}" class="w-full px-2 py-1.5 text-xs font-mono border border-slate-300 rounded bg-white" />
                  </div>
                  <div class="col-span-6 md:col-span-3">
                    <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Label</label>
                    <input data-field-edit="label" data-form-id="${form.id}" data-idx="${idx}" value="${esc(field.label)}" class="w-full px-2 py-1.5 text-xs border border-slate-300 rounded bg-white" />
                  </div>
                  <div class="col-span-6 md:col-span-2">
                    <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Input Type</label>
                    <select data-field-edit="type" data-form-id="${form.id}" data-idx="${idx}" class="w-full px-2 py-1.5 text-xs border border-slate-300 rounded bg-white">
                      ${(['text', 'email', 'phone', 'textarea', 'select', 'number', 'date', 'url', 'checkbox', 'file'] as FormFieldDef['type'][])
                        .map(
                          (t) =>
                            `<option value="${t}" ${field.type === t ? 'selected' : ''}>${t === 'file' ? 'file (File Upload)' : t}</option>`
                        )
                        .join('')}
                    </select>
                  </div>
                  <div class="col-span-6 md:col-span-2">
                    <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Field Size</label>
                    <select data-field-edit="width" data-form-id="${form.id}" data-idx="${idx}" class="w-full px-2 py-1.5 text-xs border border-slate-300 rounded bg-white">
                      ${FORM_FIELD_WIDTH_OPTIONS.map(
                        (opt) => `<option value="${opt.value}" ${widthVal === opt.value ? 'selected' : ''}>${opt.label}</option>`
                      ).join('')}
                    </select>
                  </div>
                  <div class="col-span-12 md:col-span-3">
                    <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">${field.type === 'file' ? 'Allowed File Types (comma sep, optional)' : 'Options (comma sep)'}</label>
                    <input data-field-edit="options" data-form-id="${form.id}" data-idx="${idx}" value="${esc(field.options)}" placeholder="${field.type === 'file' ? 'pdf, doc, docx, png, jpg' : 'Option A, Option B'}" class="w-full px-2 py-1.5 text-xs border border-slate-300 rounded bg-white" />
                  </div>
                </div>
                <div class="grid grid-cols-12 gap-2 items-center pt-2 border-t ${field.hidden ? 'border-amber-200/80' : 'border-slate-200/80'}">
                  <div class="col-span-6 md:col-span-4">
                    <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Default Value (fallback if not in URL)</label>
                    <input data-field-edit="defaultValue" data-form-id="${form.id}" data-idx="${idx}" value="${esc(field.defaultValue)}" placeholder="Static default..." class="w-full px-2 py-1.5 text-xs border border-slate-300 rounded bg-white" />
                  </div>
                  <div class="col-span-6 md:col-span-3">
                    <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">URL Query Param (blank = field key)</label>
                    <input data-field-edit="paramName" data-form-id="${form.id}" data-idx="${idx}" value="${esc(field.paramName ?? '')}" placeholder="${esc(field.key)}" class="w-full px-2 py-1.5 text-xs font-mono border border-slate-300 rounded bg-white" />
                  </div>
                  <div class="col-span-12 md:col-span-5 flex flex-wrap items-center gap-4 pt-3">
                    <label class="flex items-center gap-1.5 text-[11px] font-medium text-slate-700 cursor-pointer">
                      <input type="checkbox" data-field-bool="hidden" data-form-id="${form.id}" data-idx="${idx}" ${field.hidden ? 'checked' : ''} />
                      <span>Hide on Frontend</span>
                    </label>
                    <label class="flex items-center gap-1.5 text-[11px] font-medium text-slate-700 cursor-pointer">
                      <input type="checkbox" data-field-bool="allowPrefill" data-form-id="${form.id}" data-idx="${idx}" ${field.allowPrefill !== false ? 'checked' : ''} />
                      <span>Allow URL Query Prefill</span>
                    </label>
                  </div>
                </div>
              </div>
            `;
              })
              .join('')}
          </div>

          <div class="rounded-lg border border-slate-200 bg-slate-50/70 p-3 space-y-2">
            <div class="flex items-center justify-between">
              <span class="text-[11px] font-bold uppercase tracking-wide text-slate-600">Live Layout Preview (Visible Fields)</span>
              <span class="text-[11px] text-slate-500">12-column responsive grid</span>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-12 gap-2">
              ${(() => {
                const visiblePreview = form.fields.filter((f) => !f.hidden);
                if (visiblePreview.length === 0) {
                  return '<div class="md:col-span-12 text-xs text-slate-500 italic">All fields are hidden on the frontend.</div>';
                }
                return visiblePreview
                  .map((f) => {
                    const isMobOtp =
                      (form.slug === 'job-application' || form.category === 'recruitment') &&
                      (f.key === 'mobile_number' || f.key === 'phone' || f.type === 'phone');
                    const widthVal = normalizeFieldWidth(f.width, f.type, isMobOtp);
                    const colSpan = getFieldColSpanClass(f, isMobOtp);
                    return `<div class="${colSpan} rounded border border-slate-200 bg-white px-2.5 py-1.5 flex items-center justify-between gap-2 text-xs">
                      <span class="font-medium text-slate-800 truncate">${esc(f.label)}${f.required ? ' <span class="text-rose-600">*</span>' : ''}</span>
                      <span class="text-[10px] font-mono text-slate-500 shrink-0">${widthVal === 'full' ? '1/1' : widthVal}</span>
                    </div>`;
                  })
                  .join('');
              })()}
            </div>
          </div>
        </div>
      </div>
    `;
  } else if (activeTab === 'confirmations') {
    bodyHtml = `
      <div class="space-y-4">
        <div class="bg-blue-50 border border-blue-200 rounded-xl p-4 flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 class="text-sm font-bold text-blue-950">After-Submission Confirmation Rules</h2>
            <p class="text-xs text-blue-800 mt-0.5">Configure Text messages, Internal Page redirects, or External URL redirects with Query Strings, Merge Tags, Auto-formatting control, and Conditional Logic.</p>
          </div>
          <button type="button" data-action="add-confirmation" data-form-id="${form.id}"
            class="px-3.5 py-2 rounded-lg brand-btn-primary text-xs font-semibold">
            + Add Confirmation Rule
          </button>
        </div>

        <div class="text-[11px] text-slate-500 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2">
          <strong>Available Merge Tags:</strong> <span class="font-mono">${esc(mergeTagList.join('  '))}</span>
        </div>

        ${form.confirmations
          .map(
            (conf, idx) => `
          <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
              <div class="flex items-center gap-2">
                <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-[11px] font-bold">#${idx + 1}</span>
                <input data-conf-edit="name" data-form-id="${form.id}" data-idx="${idx}" value="${esc(conf.name)}" class="font-bold text-sm text-slate-900 border border-slate-200 rounded px-2 py-1" />
                ${conf.isDefault ? '<span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-bold">Default</span>' : ''}
              </div>
              <div class="flex items-center gap-3">
                <label class="flex items-center gap-1.5 text-xs font-medium text-slate-700">
                  <input type="checkbox" data-conf-bool="isActive" data-form-id="${form.id}" data-idx="${idx}" ${conf.isActive ? 'checked' : ''} /> Active
                </label>
                <label class="flex items-center gap-1.5 text-xs font-medium text-slate-700">
                  <input type="checkbox" data-conf-bool="disableAutoFormat" data-form-id="${form.id}" data-idx="${idx}" ${conf.disableAutoFormat ? 'checked' : ''} /> Disable Auto-Format
                </label>
                <button type="button" data-action="duplicate-confirmation" data-form-id="${form.id}" data-idx="${idx}" class="text-xs font-semibold text-blue-600 hover:underline">Duplicate</button>
                ${
                  !conf.isDefault
                    ? `<button type="button" data-action="delete-confirmation" data-form-id="${form.id}" data-idx="${idx}" class="text-xs font-semibold text-rose-600 hover:underline">Delete</button>`
                    : ''
                }
              </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Confirmation Type</label>
                <select data-conf-edit="type" data-form-id="${form.id}" data-idx="${idx}" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg">
                  <option value="text" ${conf.type === 'text' ? 'selected' : ''}>Text Message</option>
                  <option value="page" ${conf.type === 'page' ? 'selected' : ''}>Internal Page Redirect</option>
                  <option value="redirect" ${conf.type === 'redirect' ? 'selected' : ''}>External Redirect URL</option>
                </select>
              </div>
              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">${conf.type === 'page' ? 'Internal Page Route' : 'Redirect URL'}</label>
                <input data-conf-edit="${conf.type === 'page' ? 'pageRoute' : 'redirectUrl'}" data-form-id="${form.id}" data-idx="${idx}"
                  value="${esc(conf.type === 'page' ? conf.pageRoute : conf.redirectUrl)}"
                  placeholder="${conf.type === 'page' ? '/careers/track/{tracking_code}' : 'https://example.com/thank-you'}"
                  class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg font-mono" />
              </div>
              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Pass Field Data via Query String</label>
                <input data-conf-edit="queryString" data-form-id="${form.id}" data-idx="${idx}" value="${esc(conf.queryString)}" placeholder="entry={entry_code}&email={email}" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg font-mono" />
              </div>
            </div>

            <div>
              <label class="block text-xs font-semibold text-slate-700 mb-1">Confirmation Message (supports Merge Tags)</label>
              <textarea rows="2" data-conf-edit="message" data-form-id="${form.id}" data-idx="${idx}" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg">${esc(conf.message)}</textarea>
            </div>

            <div class="bg-slate-50 border border-slate-200 rounded-lg p-3">
              <div class="flex flex-wrap items-center gap-3">
                <label class="flex items-center gap-1.5 text-xs font-bold text-slate-700">
                  <input type="checkbox" data-conf-cond="enabled" data-form-id="${form.id}" data-idx="${idx}" ${conf.condition.enabled ? 'checked' : ''} />
                  Conditional Logic
                </label>
                <select data-conf-cond="field" data-form-id="${form.id}" data-idx="${idx}" class="px-2 py-1 text-xs border border-slate-300 rounded bg-white">
                  <option value="">-- Select Field --</option>
                  ${form.fields.map((f) => `<option value="${esc(f.key)}" ${conf.condition.field === f.key ? 'selected' : ''}>${esc(f.label)} (${esc(f.key)})</option>`).join('')}
                </select>
                <select data-conf-cond="operator" data-form-id="${form.id}" data-idx="${idx}" class="px-2 py-1 text-xs border border-slate-300 rounded bg-white">
                  ${(Object.keys(CONDITION_OPERATOR_LABELS) as ConditionOperator[])
                    .map((op) => `<option value="${op}" ${conf.condition.operator === op ? 'selected' : ''}>${CONDITION_OPERATOR_LABELS[op]}</option>`)
                    .join('')}
                </select>
                <input data-conf-cond="value" data-form-id="${form.id}" data-idx="${idx}" value="${esc(conf.condition.value)}" placeholder="Comparison value" class="px-2 py-1 text-xs border border-slate-300 rounded bg-white flex-1 min-w-[140px]" />
              </div>
            </div>
          </div>
        `
          )
          .join('')}
      </div>
    `;
  } else if (activeTab === 'notifications') {
    bodyHtml = `
      <div class="space-y-4">
        <div class="bg-indigo-50 border border-indigo-200 rounded-xl p-4 flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 class="text-sm font-bold text-indigo-950">After-Submission Email Notification Rules</h2>
            <p class="text-xs text-indigo-800 mt-0.5">Send unlimited emails on form submission, workflow completion, or entry updates with dynamic recipients, CC/BCC, Reply-To, Attachments, Merge Tags, and Conditional Logic.</p>
          </div>
          <button type="button" data-action="add-notification" data-form-id="${form.id}"
            class="px-3.5 py-2 rounded-lg brand-btn-primary text-xs font-semibold">
            + Add Notification Rule
          </button>
        </div>

        <div class="text-[11px] text-slate-500 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2">
          <strong>Available Merge Tags:</strong> <span class="font-mono">${esc(mergeTagList.join('  '))}</span>
        </div>

        ${form.notifications
          .map(
            (notif, idx) => `
          <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
              <div class="flex items-center gap-2">
                <span class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 text-[11px] font-bold">#${idx + 1}</span>
                <input data-notif-edit="name" data-form-id="${form.id}" data-idx="${idx}" value="${esc(notif.name)}" class="font-bold text-sm text-slate-900 border border-slate-200 rounded px-2 py-1" />
              </div>
              <div class="flex items-center gap-3">
                <label class="flex items-center gap-1.5 text-xs font-medium text-slate-700">
                  <input type="checkbox" data-notif-bool="isActive" data-form-id="${form.id}" data-idx="${idx}" ${notif.isActive ? 'checked' : ''} /> Active
                </label>
                <label class="flex items-center gap-1.5 text-xs font-medium text-slate-700">
                  <input type="checkbox" data-notif-bool="attachFiles" data-form-id="${form.id}" data-idx="${idx}" ${notif.attachFiles ? 'checked' : ''} /> Attach Files
                </label>
                <label class="flex items-center gap-1.5 text-xs font-medium text-slate-700">
                  <input type="checkbox" data-notif-bool="disableAutoFormat" data-form-id="${form.id}" data-idx="${idx}" ${notif.disableAutoFormat ? 'checked' : ''} /> Disable Auto-Format
                </label>
                <button type="button" data-action="duplicate-notification" data-form-id="${form.id}" data-idx="${idx}" class="text-xs font-semibold text-blue-600 hover:underline">Duplicate</button>
                <button type="button" data-action="delete-notification" data-form-id="${form.id}" data-idx="${idx}" class="text-xs font-semibold text-rose-600 hover:underline">Delete</button>
              </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Trigger Event</label>
                <select data-notif-edit="event" data-form-id="${form.id}" data-idx="${idx}" class="w-full px-2.5 py-2 text-xs border border-slate-300 rounded-lg">
                  <option value="form_submitted" ${notif.event === 'form_submitted' ? 'selected' : ''}>Form is Submitted</option>
                  <option value="workflow_completed" ${notif.event === 'workflow_completed' ? 'selected' : ''}>Workflow Completed</option>
                  <option value="entry_updated" ${notif.event === 'entry_updated' ? 'selected' : ''}>Entry Updated</option>
                </select>
              </div>
              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Send To Type</label>
                <select data-notif-edit="sendToType" data-form-id="${form.id}" data-idx="${idx}" class="w-full px-2.5 py-2 text-xs border border-slate-300 rounded-lg">
                  <option value="email" ${notif.sendToType === 'email' ? 'selected' : ''}>Enter Email Address</option>
                  <option value="field" ${notif.sendToType === 'field' ? 'selected' : ''}>Select Email Field</option>
                  <option value="role" ${notif.sendToType === 'role' ? 'selected' : ''}>Assign by User Role</option>
                </select>
              </div>
              <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Recipient</label>
                ${
                  notif.sendToType === 'email'
                    ? `<input data-notif-edit="sendToEmail" data-form-id="${form.id}" data-idx="${idx}" value="${esc(notif.sendToEmail)}" placeholder="hr@company.com" class="w-full px-2.5 py-2 text-xs border border-slate-300 rounded-lg" />`
                    : notif.sendToType === 'field'
                      ? `<select data-notif-edit="sendToField" data-form-id="${form.id}" data-idx="${idx}" class="w-full px-2.5 py-2 text-xs border border-slate-300 rounded-lg">
                          ${form.fields.map((f) => `<option value="${esc(f.key)}" ${notif.sendToField === f.key ? 'selected' : ''}>${esc(f.label)} ({${esc(f.key)}})</option>`).join('')}
                        </select>`
                      : `<select data-notif-edit="sendToRole" data-form-id="${form.id}" data-idx="${idx}" class="w-full px-2.5 py-2 text-xs border border-slate-300 rounded-lg">
                          ${data.roles.map((r) => `<option value="${esc(r.slug)}" ${notif.sendToRole === r.slug ? 'selected' : ''}>${esc(r.name)}</option>`).join('')}
                        </select>`
                }
              </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-5 gap-3">
              <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">From Name</label>
                <input data-notif-edit="fromName" data-form-id="${form.id}" data-idx="${idx}" value="${esc(notif.fromName)}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg" />
              </div>
              <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">From Email</label>
                <input data-notif-edit="fromEmail" data-form-id="${form.id}" data-idx="${idx}" value="${esc(notif.fromEmail)}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg" />
              </div>
              <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Reply-To</label>
                <input data-notif-edit="replyTo" data-form-id="${form.id}" data-idx="${idx}" value="${esc(notif.replyTo)}" placeholder="{email}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg" />
              </div>
              <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">CC</label>
                <input data-notif-edit="cc" data-form-id="${form.id}" data-idx="${idx}" value="${esc(notif.cc)}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg" />
              </div>
              <div>
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">BCC</label>
                <input data-notif-edit="bcc" data-form-id="${form.id}" data-idx="${idx}" value="${esc(notif.bcc)}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg" />
              </div>
            </div>

            <div>
              <label class="block text-xs font-semibold text-slate-700 mb-1">Email Subject</label>
              <input data-notif-edit="subject" data-form-id="${form.id}" data-idx="${idx}" value="${esc(notif.subject)}" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg" />
            </div>
            <div>
              <label class="block text-xs font-semibold text-slate-700 mb-1">Email Body (Merge Tags supported)</label>
              <textarea rows="3" data-notif-edit="message" data-form-id="${form.id}" data-idx="${idx}" class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg">${esc(notif.message)}</textarea>
            </div>

            <div class="bg-slate-50 border border-slate-200 rounded-lg p-3">
              <div class="flex flex-wrap items-center gap-3">
                <label class="flex items-center gap-1.5 text-xs font-bold text-slate-700">
                  <input type="checkbox" data-notif-cond="enabled" data-form-id="${form.id}" data-idx="${idx}" ${notif.condition.enabled ? 'checked' : ''} />
                  Conditional Notification
                </label>
                <select data-notif-cond="field" data-form-id="${form.id}" data-idx="${idx}" class="px-2 py-1 text-xs border border-slate-300 rounded bg-white">
                  <option value="">-- Select Field --</option>
                  ${form.fields.map((f) => `<option value="${esc(f.key)}" ${notif.condition.field === f.key ? 'selected' : ''}>${esc(f.label)}</option>`).join('')}
                </select>
                <select data-notif-cond="operator" data-form-id="${form.id}" data-idx="${idx}" class="px-2 py-1 text-xs border border-slate-300 rounded bg-white">
                  ${(Object.keys(CONDITION_OPERATOR_LABELS) as ConditionOperator[])
                    .map((op) => `<option value="${op}" ${notif.condition.operator === op ? 'selected' : ''}>${CONDITION_OPERATOR_LABELS[op]}</option>`)
                    .join('')}
                </select>
                <input data-notif-cond="value" data-form-id="${form.id}" data-idx="${idx}" value="${esc(notif.condition.value)}" placeholder="Value" class="px-2 py-1 text-xs border border-slate-300 rounded bg-white flex-1 min-w-[140px]" />
              </div>
            </div>
          </div>
        `
          )
          .join('')}
      </div>
    `;
  } else if (activeTab === 'workflow') {
    // 3. Multi-Step Workflow Automation Studio
    const steps = form.workflow.steps;
    const routingOptions = (selected: string, includeNext = true) => `
      ${includeNext ? `<option value="next" ${selected === 'next' ? 'selected' : ''}>Next Step in Sequence</option>` : ''}
      <option value="complete" ${selected === 'complete' ? 'selected' : ''}>Complete / End Workflow</option>
      ${steps.map((s, i) => `<option value="${esc(s.id)}" ${selected === s.id ? 'selected' : ''}>Jump to Step ${i + 1}: ${esc(s.name)}</option>`).join('')}
    `;

    bodyHtml = `
      <div class="space-y-5">
        <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4">
          <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
              <h2 class="text-base font-bold text-slate-900">General Workflow Settings</h2>
              <p class="text-xs text-slate-500">Define workflow identity, activation, step sequence, conditional logic, scheduling, due dates, expiration, and routing.</p>
            </div>
            <div class="flex items-center gap-3">
              <label class="flex items-center gap-2 text-xs font-semibold text-slate-700 bg-slate-50 border border-slate-200 rounded-lg px-3 py-2 cursor-pointer">
                <input type="checkbox" data-wf-meta-bool="isActive" data-form-id="${form.id}" ${form.workflow.isActive ? 'checked' : ''} />
                Workflow Enabled
              </label>
              <button type="button" data-action="add-wf-step" data-form-id="${form.id}"
                class="px-3.5 py-2 rounded-lg brand-btn-primary text-xs font-semibold">
                + Add Workflow Step
              </button>
            </div>
          </div>

          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
              <label class="block text-xs font-semibold text-slate-700 mb-1">Workflow Name</label>
              <input data-wf-meta="workflowName" data-form-id="${form.id}" value="${esc(form.workflow.workflowName)}" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg" />
            </div>
            <div>
              <label class="block text-xs font-semibold text-slate-700 mb-1">Internal Description</label>
              <input data-wf-meta="description" data-form-id="${form.id}" value="${esc(form.workflow.description)}" class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg" />
            </div>
          </div>

          ${
            steps.length > 0
              ? `
            <div class="pt-2 border-t border-slate-100">
              <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-2">Step Navigator (Jump to step)</p>
              <div class="flex flex-wrap gap-1.5">
                ${steps
                  .map(
                    (s, i) => `
                  <a href="#wf-step-${esc(s.id)}" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg border text-xs font-medium ${
                    s.isActive
                      ? 'bg-slate-50 border-slate-200 text-slate-700 hover:bg-blue-50 hover:border-blue-200'
                      : 'bg-slate-100 border-slate-200 text-slate-400 line-through'
                  }">
                    <span class="font-bold text-slate-500">${i + 1}.</span>
                    <span>${esc(s.name)}</span>
                    <span class="text-[10px] text-slate-400">(${esc(STEP_TYPE_LABELS[s.type].split(' ')[0])})</span>
                  </a>
                `
                  )
                  .join('')}
              </div>
            </div>
          `
              : ''
          }
        </div>

        <div class="space-y-4">
          ${steps
            .map((step, idx) => {
              const stepSpecificHtml = renderStepSpecificPanel(data, form, step, idx, routingOptions);
              return `
              <div id="wf-step-${esc(step.id)}" class="bg-white rounded-xl border border-slate-200 ${highlightBorderClass(step.highlight)} p-5 space-y-4 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                  <div class="flex items-center gap-2 flex-wrap">
                    <span class="px-2 py-0.5 rounded bg-slate-900 text-white text-[11px] font-bold">Step ${idx + 1}</span>
                    <input data-step-edit="name" data-form-id="${form.id}" data-idx="${idx}" value="${esc(step.name)}" class="font-bold text-sm text-slate-900 border border-slate-200 rounded px-2.5 py-1 min-w-[220px]" />
                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 text-[11px] font-semibold">${esc(STEP_TYPE_LABELS[step.type])}</span>
                  </div>
                  <div class="flex items-center gap-2 flex-wrap">
                    <label class="flex items-center gap-1 text-xs font-medium text-slate-700 mr-1">
                      <input type="checkbox" data-step-bool="isActive" data-form-id="${form.id}" data-idx="${idx}" ${step.isActive ? 'checked' : ''} /> Active
                    </label>
                    <button type="button" data-action="move-wf-step" data-dir="up" data-form-id="${form.id}" data-idx="${idx}" ${idx === 0 ? 'disabled' : ''} class="px-2 py-1 text-xs border border-slate-200 rounded hover:bg-slate-50 disabled:opacity-40">Up</button>
                    <button type="button" data-action="move-wf-step" data-dir="down" data-form-id="${form.id}" data-idx="${idx}" ${idx === steps.length - 1 ? 'disabled' : ''} class="px-2 py-1 text-xs border border-slate-200 rounded hover:bg-slate-50 disabled:opacity-40">Down</button>
                    <button type="button" data-action="duplicate-wf-step" data-form-id="${form.id}" data-idx="${idx}" class="px-2 py-1 text-xs text-blue-700 border border-blue-200 rounded hover:bg-blue-50">Duplicate</button>
                    <button type="button" data-action="delete-wf-step" data-form-id="${form.id}" data-idx="${idx}" class="px-2 py-1 text-xs text-rose-700 border border-rose-200 rounded hover:bg-rose-50">Delete</button>
                  </div>
                </div>

                <!-- Common Step Settings -->
                <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                  <div>
                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">Step Type</label>
                    <select data-step-edit="type" data-form-id="${form.id}" data-idx="${idx}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg">
                      ${(Object.keys(STEP_TYPE_LABELS) as AutomationStepType[])
                        .map((t) => `<option value="${t}" ${step.type === t ? 'selected' : ''}>${STEP_TYPE_LABELS[t]}</option>`)
                        .join('')}
                    </select>
                  </div>
                  <div>
                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">Visual Highlight</label>
                    <select data-step-edit="highlight" data-form-id="${form.id}" data-idx="${idx}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg">
                      ${(Object.keys(STEP_HIGHLIGHT_LABELS) as StepHighlight[])
                        .map((h) => `<option value="${h}" ${step.highlight === h ? 'selected' : ''}>${STEP_HIGHLIGHT_LABELS[h]}</option>`)
                        .join('')}
                    </select>
                  </div>
                  <div>
                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">Next Step Progression</label>
                    <select data-step-edit="nextStep" data-form-id="${form.id}" data-idx="${idx}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg">
                      ${routingOptions(step.nextStep)}
                    </select>
                  </div>
                  <div>
                    <label class="block text-[11px] font-semibold text-slate-600 mb-1">Due Date (Days after start)</label>
                    <input type="number" min="0" data-step-edit="dueDays" data-form-id="${form.id}" data-idx="${idx}" value="${step.dueDays ?? ''}" placeholder="e.g., 3" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg" />
                  </div>
                </div>

                <div>
                  <label class="block text-[11px] font-semibold text-slate-600 mb-1">Internal Step Description</label>
                  <input data-step-edit="description" data-form-id="${form.id}" data-idx="${idx}" value="${esc(step.description)}" placeholder="Internal notes explaining what this step accomplishes" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg" />
                </div>

                <!-- Step Condition, Schedule & Expiration -->
                <div class="grid grid-cols-1 lg:grid-cols-3 gap-3 bg-slate-50 border border-slate-200 rounded-lg p-3">
                  <div class="space-y-1.5">
                    <label class="flex items-center gap-1.5 text-xs font-bold text-slate-700">
                      <input type="checkbox" data-step-cond="enabled" data-form-id="${form.id}" data-idx="${idx}" ${step.condition.enabled ? 'checked' : ''} />
                      Step Condition
                    </label>
                    <div class="grid grid-cols-3 gap-1">
                      <select data-step-cond="field" data-form-id="${form.id}" data-idx="${idx}" class="px-1.5 py-1 text-[11px] border border-slate-300 rounded bg-white">
                        <option value="">Field</option>
                        ${form.fields.map((f) => `<option value="${esc(f.key)}" ${step.condition.field === f.key ? 'selected' : ''}>${esc(f.key)}</option>`).join('')}
                      </select>
                      <select data-step-cond="operator" data-form-id="${form.id}" data-idx="${idx}" class="px-1.5 py-1 text-[11px] border border-slate-300 rounded bg-white">
                        ${(Object.keys(CONDITION_OPERATOR_LABELS) as ConditionOperator[])
                          .map((op) => `<option value="${op}" ${step.condition.operator === op ? 'selected' : ''}>${op}</option>`)
                          .join('')}
                      </select>
                      <input data-step-cond="value" data-form-id="${form.id}" data-idx="${idx}" value="${esc(step.condition.value)}" placeholder="Value" class="px-1.5 py-1 text-[11px] border border-slate-300 rounded bg-white" />
                    </div>
                  </div>

                  <div class="space-y-1.5">
                    <label class="flex items-center gap-1.5 text-xs font-bold text-slate-700">
                      <input type="checkbox" data-step-sched="enabled" data-form-id="${form.id}" data-idx="${idx}" ${step.schedule.enabled ? 'checked' : ''} />
                      Step Schedule Delay
                    </label>
                    <div class="grid grid-cols-2 gap-1.5">
                      <input type="number" min="0" data-step-sched="delayValue" data-form-id="${form.id}" data-idx="${idx}" value="${step.schedule.delayValue}" class="px-2 py-1 text-[11px] border border-slate-300 rounded bg-white" />
                      <select data-step-sched="delayUnit" data-form-id="${form.id}" data-idx="${idx}" class="px-2 py-1 text-[11px] border border-slate-300 rounded bg-white">
                        <option value="minutes" ${step.schedule.delayUnit === 'minutes' ? 'selected' : ''}>Minutes</option>
                        <option value="hours" ${step.schedule.delayUnit === 'hours' ? 'selected' : ''}>Hours</option>
                        <option value="days" ${step.schedule.delayUnit === 'days' ? 'selected' : ''}>Days</option>
                      </select>
                    </div>
                  </div>

                  <div class="space-y-1.5">
                    <label class="flex items-center gap-1.5 text-xs font-bold text-slate-700">
                      <input type="checkbox" data-step-exp="enabled" data-form-id="${form.id}" data-idx="${idx}" ${step.expiration.enabled ? 'checked' : ''} />
                      Task Expiration
                    </label>
                    <div class="grid grid-cols-2 gap-1.5">
                      <input type="number" min="1" data-step-exp="days" data-form-id="${form.id}" data-idx="${idx}" value="${step.expiration.days}" placeholder="Days" class="px-2 py-1 text-[11px] border border-slate-300 rounded bg-white" />
                      <select data-step-exp="action" data-form-id="${form.id}" data-idx="${idx}" class="px-2 py-1 text-[11px] border border-slate-300 rounded bg-white">
                        <option value="expire_step" ${step.expiration.action === 'expire_step' ? 'selected' : ''}>Expire Task</option>
                        <option value="mark_rejected" ${step.expiration.action === 'mark_rejected' ? 'selected' : ''}>Mark Rejected</option>
                        <option value="route_next" ${step.expiration.action === 'route_next' ? 'selected' : ''}>Route Next</option>
                      </select>
                    </div>
                  </div>
                </div>

                <!-- Step-Type Specific Panel -->
                ${stepSpecificHtml}
              </div>
            `;
            })
            .join('')}
        </div>
      </div>
    `;
  } else if (activeTab === 'webhooks') {
    const buildWebhookUrl = (wh: IncomingWebhookConfig) => {
      const prefix = wh.apiVersion === 'rest' ? '/api/webhooks' : `/api/webhooks/${wh.apiVersion}`;
      return `${prefix}/forms/${form.slug}/${wh.id}`;
    };
    const samplePayloadObj: Record<string, unknown> = {};
    form.fields.slice(0, 4).forEach((f) => {
      samplePayloadObj[f.key] =
        f.type === 'email'
          ? 'external.user@partner.io'
          : f.type === 'phone'
            ? '+1 555 204 8810'
            : f.type === 'select' && f.options
              ? f.options.split(',')[0].trim()
              : `Sample ${f.label}`;
    });
    const defaultSampleJson = JSON.stringify(samplePayloadObj, null, 2);

    bodyHtml = `
      <div class="space-y-5">
        <div class="bg-teal-50 border border-teal-200 rounded-xl p-4 flex flex-wrap items-center justify-between gap-3">
          <div>
            <h2 class="text-sm font-bold text-teal-950">Incoming Webhooks — Create Entries & Start Workflows via HTTP POST</h2>
            <p class="text-xs text-teal-800 mt-0.5">
              Connect external applications using REST, Web API v1, or Web API v2 routes. Accepts <code>application/json</code>, <code>application/x-www-form-urlencoded</code>, and <code>multipart/form-data</code>, sanitizes values by field type, and returns HTTP 201 with <code>entry_id</code>.
            </p>
          </div>
          <button type="button" data-action="add-incoming-webhook" data-form-id="${form.id}"
            class="px-3.5 py-2 rounded-lg brand-btn-primary text-xs font-semibold">
            + Add Incoming Webhook
          </button>
        </div>

        <div class="bg-amber-50 border border-amber-200 rounded-lg px-4 py-2.5 text-xs text-amber-900">
          <strong>Sanitization vs. Business-Rule Validation:</strong> Incoming values are always automatically sanitized by field type (email, phone, URL, number, arrays/checkboxes). Enable <em>Enforce Business-Rule Validation</em> per webhook when you also want strict required-field and dropdown option checks before creating an entry.
        </div>

        ${
          form.incomingWebhooks.length === 0
            ? `<div class="bg-white rounded-xl border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500">
                No incoming webhooks configured for this form yet. Click <strong>+ Add Incoming Webhook</strong> to generate a unique endpoint URL, API Key, and API Secret.
              </div>`
            : form.incomingWebhooks
                .map((wh, idx) => {
                  const endpoint = buildWebhookUrl(wh);
                  const customSample =
                    wh.fieldMapping.includes('candidate.name.first')
                      ? JSON.stringify(
                          {
                            candidate: {
                              name: { first: 'Jordan', last: 'Patel' },
                              contact: { email: 'jordan.patel@example.com', phone: '+1 415 555 0198' },
                            },
                            job: { title: 'Senior Backend Engineer' },
                            meta: { source: 'Partner ATS' },
                          },
                          null,
                          2
                        )
                      : defaultSampleJson;
                  return `
                  <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-4 shadow-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
                      <div class="flex items-center gap-2 flex-wrap">
                        <span class="px-2 py-0.5 rounded bg-teal-600 text-white text-[11px] font-bold">POST</span>
                        <input data-wh-edit="name" data-form-id="${form.id}" data-idx="${idx}" value="${esc(wh.name)}" class="font-bold text-sm text-slate-900 border border-slate-200 rounded px-2.5 py-1 min-w-[220px]" />
                        <span class="text-[11px] font-mono text-slate-400">${esc(wh.id)}</span>
                      </div>
                      <div class="flex items-center gap-3">
                        <label class="flex items-center gap-1.5 text-xs font-medium text-slate-700">
                          <input type="checkbox" data-wh-bool="isActive" data-form-id="${form.id}" data-idx="${idx}" ${wh.isActive ? 'checked' : ''} /> Active
                        </label>
                        <button type="button" data-action="regen-incoming-webhook-keys" data-form-id="${form.id}" data-idx="${idx}" class="text-xs font-semibold text-blue-600 hover:underline">Regenerate Keys</button>
                        <button type="button" data-action="delete-incoming-webhook" data-form-id="${form.id}" data-idx="${idx}" class="text-xs font-semibold text-rose-600 hover:underline">Delete</button>
                      </div>
                    </div>

                    <div class="bg-slate-900 text-teal-300 rounded-lg px-3.5 py-2.5 font-mono text-xs flex flex-wrap items-center justify-between gap-2">
                      <span class="break-all">POST ${esc(endpoint)}</span>
                      <span class="text-[10px] text-slate-400">Also supports /api/webhooks/v1/... &amp; /api/webhooks/v2/...</span>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                      <div>
                        <label class="block text-[11px] font-semibold text-slate-600 mb-1">API Route Version</label>
                        <select data-wh-edit="apiVersion" data-form-id="${form.id}" data-idx="${idx}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">
                          <option value="rest" ${wh.apiVersion === 'rest' ? 'selected' : ''}>REST API (/api/webhooks/...)</option>
                          <option value="v1" ${wh.apiVersion === 'v1' ? 'selected' : ''}>Web API v1 (/api/webhooks/v1/...)</option>
                          <option value="v2" ${wh.apiVersion === 'v2' ? 'selected' : ''}>Web API v2 (/api/webhooks/v2/...)</option>
                        </select>
                      </div>
                      <div>
                        <label class="block text-[11px] font-semibold text-slate-600 mb-1">API Key (X-Webhook-Key)</label>
                        <input data-wh-edit="apiKey" data-form-id="${form.id}" data-idx="${idx}" value="${esc(wh.apiKey)}" class="w-full px-2.5 py-1.5 text-xs font-mono border border-slate-300 rounded-lg bg-slate-50" />
                      </div>
                      <div>
                        <label class="block text-[11px] font-semibold text-slate-600 mb-1">API Secret (X-Webhook-Secret / HMAC)</label>
                        <input data-wh-edit="apiSecret" data-form-id="${form.id}" data-idx="${idx}" value="${esc(wh.apiSecret)}" class="w-full px-2.5 py-1.5 text-xs font-mono border border-slate-300 rounded-lg bg-slate-50" />
                      </div>
                    </div>

                    <div>
                      <label class="block text-[11px] font-semibold text-slate-600 mb-1">
                        Incoming Parameter Field Mapping (one <code>form_field=incoming.path</code> per line — supports nested JSON, arrays, &amp; composite <code>{first} {last}</code>)
                      </label>
                      <textarea rows="4" data-wh-edit="fieldMapping" data-form-id="${form.id}" data-idx="${idx}" placeholder="full_name={candidate.name.first} {candidate.name.last}&#10;email=candidate.contact.email" class="w-full px-3 py-2 text-xs font-mono border border-slate-300 rounded-lg">${esc(wh.fieldMapping)}</textarea>
                    </div>

                    <div class="flex flex-wrap gap-5 pt-1">
                      <label class="flex items-center gap-1.5 text-xs font-medium text-slate-700 cursor-pointer">
                        <input type="checkbox" data-wh-bool="requireHttps" data-form-id="${form.id}" data-idx="${idx}" ${wh.requireHttps ? 'checked' : ''} />
                        Require HTTPS/SSL in Production
                      </label>
                      <label class="flex items-center gap-1.5 text-xs font-medium text-slate-700 cursor-pointer">
                        <input type="checkbox" data-wh-bool="validateRules" data-form-id="${form.id}" data-idx="${idx}" ${wh.validateRules ? 'checked' : ''} />
                        Enforce Business-Rule Validation (Required Fields &amp; Dropdown Options)
                      </label>
                    </div>

                    <form data-sim-create-webhook="${esc(wh.id)}" data-form-id="${form.id}" class="bg-slate-50 border border-slate-200 rounded-lg p-4 space-y-3">
                      <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                          <p class="text-xs font-bold text-slate-800">Test Incoming Webhook (Live Entry Simulator)</p>
                          <p class="text-[11px] text-slate-500">Simulates an authenticated external POST to create an entry and launch the workflow immediately.</p>
                        </div>
                        <select name="format" class="px-2.5 py-1 text-xs border border-slate-300 rounded bg-white">
                          <option value="json">application/json</option>
                          <option value="form-urlencoded">application/x-www-form-urlencoded</option>
                          <option value="multipart">multipart/form-data</option>
                        </select>
                      </div>
                      <textarea name="payload" rows="4" class="w-full px-3 py-2 text-xs font-mono border border-slate-300 rounded-lg bg-white">${esc(customSample)}</textarea>
                      <div class="grid grid-cols-1 md:grid-cols-3 gap-2 items-end">
                        <div>
                          <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Header: X-Webhook-Key</label>
                          <input name="apiKey" value="${esc(wh.apiKey)}" class="w-full px-2 py-1 text-[11px] font-mono border border-slate-300 rounded bg-white" />
                        </div>
                        <div>
                          <label class="block text-[10px] font-semibold text-slate-500 mb-0.5">Header: X-Webhook-Secret</label>
                          <input name="apiSecret" value="${esc(wh.apiSecret)}" class="w-full px-2 py-1 text-[11px] font-mono border border-slate-300 rounded bg-white" />
                        </div>
                        <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-teal-600 hover:bg-teal-700 text-white text-xs font-semibold">
                          Send Simulated POST &rarr;
                        </button>
                      </div>
                    </form>
                  </div>
                `;
                })
                .join('')
        }
      </div>
    `;
  }

  return `
    <div class="space-y-5">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
          <button type="button" data-action="go-view" data-view="forms" class="text-xs font-semibold text-blue-600 hover:underline mb-1 inline-block">&larr; Back to All Forms</button>
          <h1 class="text-2xl font-bold text-slate-900">${esc(form.name)} — Settings</h1>
          <p class="text-xs text-slate-500 mt-0.5">All changes auto-save immediately to your live workspace and take effect on the next submission.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <button type="button" data-action="export-form-json" data-form-id="${form.id}"
            class="px-3 py-2 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50">
            Export JSON
          </button>
          <label class="px-3 py-2 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer">
            Import JSON
            <input type="file" id="import-form-json-input" data-form-id="${form.id}" accept=".json,application/json" class="hidden" />
          </label>
          <button type="button" data-action="open-form-submit" data-form-id="${form.id}"
            class="px-3.5 py-2 rounded-lg brand-btn-primary text-xs font-semibold shadow-sm">
            Test Live Submission
          </button>
          <button type="button" data-action="go-view" data-view="workflows_dashboard"
            class="px-3.5 py-2 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50">
            Workflow Dashboard
          </button>
        </div>
      </div>

      <div class="flex flex-wrap gap-1 border-b border-slate-200 pb-2">
        ${tabs
          .map(
            (t) => `
          <button type="button" data-action="open-form-settings" data-form-id="${form.id}" data-tab="${t.id}"
            class="px-3.5 py-2 rounded-lg text-xs font-semibold transition ${
              activeTab === t.id
                ? 'brand-btn-primary shadow-sm'
                : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
            }">
            ${t.label} ${t.count !== undefined ? `<span class="ml-1 opacity-80">(${t.count})</span>` : ''}
          </button>
        `
          )
          .join('')}
      </div>

      ${bodyHtml}
    </div>
  `;
}

function renderStepSpecificPanel(
  data: AppData,
  form: HrmsFormRecord,
  step: AutomationWorkflowStep,
  idx: number,
  routingOptions: (selected: string, includeNext?: boolean) => string
): string {
  const roleCheckboxes = `
    <div>
      <label class="block text-[11px] font-semibold text-slate-600 mb-1">Assigned Roles</label>
      <div class="flex flex-wrap gap-2">
        ${data.roles
          .map(
            (r) => `
          <label class="inline-flex items-center gap-1.5 text-xs bg-white border border-slate-200 rounded px-2 py-1 cursor-pointer">
            <input type="checkbox" data-step-role="${esc(r.slug)}" data-form-id="${form.id}" data-idx="${idx}" ${step.assigneeRoles.includes(r.slug) ? 'checked' : ''} />
            <span>${esc(r.name)}</span>
          </label>
        `
          )
          .join('')}
      </div>
    </div>
  `;

  const editableFieldsCheckboxes = `
    <div>
      <label class="block text-[11px] font-semibold text-slate-600 mb-1">Editable Fields During Step</label>
      <div class="flex flex-wrap gap-2">
        ${form.fields
          .map(
            (f) => `
          <label class="inline-flex items-center gap-1.5 text-xs bg-white border border-slate-200 rounded px-2 py-1 cursor-pointer">
            <input type="checkbox" data-step-editable="${esc(f.key)}" data-form-id="${form.id}" data-idx="${idx}" ${step.editableFields.includes(f.key) ? 'checked' : ''} />
            <span>${esc(f.label)}</span>
          </label>
        `
          )
          .join('')}
      </div>
    </div>
  `;

  if (step.type === 'approval') {
    return `
      <div class="bg-blue-50/50 border border-blue-200 rounded-lg p-4 space-y-3">
        <h4 class="text-xs font-bold uppercase tracking-wider text-blue-900">Approval Step Settings</h4>
        ${roleCheckboxes}
        ${editableFieldsCheckboxes}
        <div>
          <label class="block text-[11px] font-semibold text-slate-600 mb-1">Approval Instructions</label>
          <textarea rows="2" data-step-edit="instructions" data-form-id="${form.id}" data-idx="${idx}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">${esc(step.instructions)}</textarea>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">On Approval Routing</label>
            <select data-step-edit="approvalRouting" data-form-id="${form.id}" data-idx="${idx}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">
              ${routingOptions(step.approvalRouting)}
            </select>
          </div>
          <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">On Rejection Routing</label>
            <select data-step-edit="rejectionRouting" data-form-id="${form.id}" data-idx="${idx}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">
              ${routingOptions(step.rejectionRouting, false)}
            </select>
          </div>
          <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Approval Confirmation Message</label>
            <input data-step-edit="approvalConfirmation" data-form-id="${form.id}" data-idx="${idx}" value="${esc(step.approvalConfirmation)}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white" />
          </div>
          <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Rejection Confirmation Message</label>
            <input data-step-edit="rejectionConfirmation" data-form-id="${form.id}" data-idx="${idx}" value="${esc(step.rejectionConfirmation)}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white" />
          </div>
        </div>
        <div class="flex flex-wrap gap-4 pt-1">
          <label class="flex items-center gap-1.5 text-xs font-medium text-slate-700">
            <input type="checkbox" data-step-bool="requireComments" data-form-id="${form.id}" data-idx="${idx}" ${step.requireComments ? 'checked' : ''} /> Require Approval/Rejection Comments
          </label>
          <label class="flex items-center gap-1.5 text-xs font-medium text-slate-700">
            <input type="checkbox" data-step-bool="sendEmailNotification" data-form-id="${form.id}" data-idx="${idx}" ${step.sendEmailNotification ? 'checked' : ''} /> Send Assignee Email Notification
          </label>
        </div>
      </div>
    `;
  }

  if (step.type === 'user_input') {
    return `
      <div class="bg-indigo-50/50 border border-indigo-200 rounded-lg p-4 space-y-3">
        <h4 class="text-xs font-bold uppercase tracking-wider text-indigo-900">User Input Step Settings</h4>
        ${roleCheckboxes}
        ${editableFieldsCheckboxes}
        <div>
          <label class="block text-[11px] font-semibold text-slate-600 mb-1">Assignee Instructions</label>
          <textarea rows="2" data-step-edit="instructions" data-form-id="${form.id}" data-idx="${idx}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">${esc(step.instructions)}</textarea>
        </div>
        <div>
          <label class="block text-[11px] font-semibold text-slate-600 mb-1">Input Saved Confirmation Message</label>
          <input data-step-edit="confirmationMessage" data-form-id="${form.id}" data-idx="${idx}" value="${esc(step.confirmationMessage)}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white" />
        </div>
        <div class="flex flex-wrap gap-4">
          <label class="flex items-center gap-1.5 text-xs font-medium text-slate-700">
            <input type="checkbox" data-step-bool="allowResubmission" data-form-id="${form.id}" data-idx="${idx}" ${step.allowResubmission ? 'checked' : ''} /> Allow Resubmission / Save Draft
          </label>
          <label class="flex items-center gap-1.5 text-xs font-medium text-slate-700">
            <input type="checkbox" data-step-bool="sendEmailNotification" data-form-id="${form.id}" data-idx="${idx}" ${step.sendEmailNotification ? 'checked' : ''} /> Send Email Notification
          </label>
        </div>
      </div>
    `;
  }

  if (step.type === 'notification') {
    return `
      <div class="bg-emerald-50/50 border border-emerald-200 rounded-lg p-4 space-y-3">
        <h4 class="text-xs font-bold uppercase tracking-wider text-emerald-900">Workflow Notification Step Settings</h4>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
          <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Send To Type</label>
            <select data-step-edit="sendToType" data-form-id="${form.id}" data-idx="${idx}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">
              <option value="field" ${step.sendToType === 'field' ? 'selected' : ''}>Email Field</option>
              <option value="email" ${step.sendToType === 'email' ? 'selected' : ''}>Specific Email</option>
              <option value="role" ${step.sendToType === 'role' ? 'selected' : ''}>User Role</option>
            </select>
          </div>
          <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Recipient</label>
            ${
              step.sendToType === 'email'
                ? `<input data-step-edit="sendToEmail" data-form-id="${form.id}" data-idx="${idx}" value="${esc(step.sendToEmail)}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white" />`
                : step.sendToType === 'field'
                  ? `<select data-step-edit="sendToField" data-form-id="${form.id}" data-idx="${idx}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">
                      ${form.fields.map((f) => `<option value="${esc(f.key)}" ${step.sendToField === f.key ? 'selected' : ''}>${esc(f.label)}</option>`).join('')}
                    </select>`
                  : `<select data-step-edit="sendToRole" data-form-id="${form.id}" data-idx="${idx}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">
                      ${data.roles.map((r) => `<option value="${esc(r.slug)}" ${step.sendToRole === r.slug ? 'selected' : ''}>${esc(r.name)}</option>`).join('')}
                    </select>`
            }
          </div>
          <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">CC</label>
            <input data-step-edit="cc" data-form-id="${form.id}" data-idx="${idx}" value="${esc(step.cc)}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white" />
          </div>
          <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Reply-To</label>
            <input data-step-edit="replyTo" data-form-id="${form.id}" data-idx="${idx}" value="${esc(step.replyTo)}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white" />
          </div>
        </div>
        <div>
          <label class="block text-[11px] font-semibold text-slate-600 mb-1">Subject (Merge Tags supported)</label>
          <input data-step-edit="subject" data-form-id="${form.id}" data-idx="${idx}" value="${esc(step.subject)}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white" />
        </div>
        <div>
          <label class="block text-[11px] font-semibold text-slate-600 mb-1">Message</label>
          <textarea rows="2" data-step-edit="message" data-form-id="${form.id}" data-idx="${idx}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">${esc(step.message)}</textarea>
        </div>
      </div>
    `;
  }

  if (step.type === 'outgoing_webhook') {
    return `
      <div class="bg-violet-50/50 border border-violet-200 rounded-lg p-4 space-y-3">
        <h4 class="text-xs font-bold uppercase tracking-wider text-violet-900">Outgoing Webhook Settings</h4>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
          <div class="md:col-span-2">
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Request URL</label>
            <input data-step-edit="requestUrl" data-form-id="${form.id}" data-idx="${idx}" value="${esc(step.requestUrl)}" placeholder="https://api.example.com/webhooks/hrms" class="w-full px-2.5 py-1.5 text-xs font-mono border border-slate-300 rounded-lg bg-white" />
          </div>
          <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">HTTP Method</label>
            <select data-step-edit="httpMethod" data-form-id="${form.id}" data-idx="${idx}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">
              ${(['POST', 'PUT', 'PATCH', 'GET'] as const).map((m) => `<option value="${m}" ${step.httpMethod === m ? 'selected' : ''}>${m}</option>`).join('')}
            </select>
          </div>
          <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Authentication</label>
            <select data-step-edit="authType" data-form-id="${form.id}" data-idx="${idx}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">
              <option value="none" ${step.authType === 'none' ? 'selected' : ''}>None</option>
              <option value="bearer" ${step.authType === 'bearer' ? 'selected' : ''}>Bearer Token</option>
              <option value="api_key" ${step.authType === 'api_key' ? 'selected' : ''}>X-API-Key Header</option>
              <option value="basic" ${step.authType === 'basic' ? 'selected' : ''}>Basic Auth</option>
            </select>
          </div>
        </div>
        <div>
          <label class="block text-[11px] font-semibold text-slate-600 mb-1">JSON Field Mapping (one key=value per line, Merge Tags supported)</label>
          <textarea rows="3" data-step-edit="fieldMapping" data-form-id="${form.id}" data-idx="${idx}" class="w-full px-2.5 py-1.5 text-xs font-mono border border-slate-300 rounded-lg bg-white">${esc(step.fieldMapping)}</textarea>
        </div>
      </div>
    `;
  }

  if (step.type === 'incoming_webhook') {
    const callbackUrl = `/api/webhooks/entries/{entry_code}/steps/${step.id}`;
    return `
      <div class="bg-teal-50/60 border border-teal-200 rounded-lg p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h4 class="text-xs font-bold uppercase tracking-wider text-teal-900">Incoming Webhook Step (Pause &amp; Resume)</h4>
          <button type="button" data-action="regen-step-webhook-keys" data-form-id="${form.id}" data-idx="${idx}"
            class="px-2.5 py-1 rounded border border-teal-300 bg-white text-[11px] font-semibold text-teal-800 hover:bg-teal-50">
            Regenerate API Key &amp; Secret
          </button>
        </div>
        <div class="bg-slate-900 text-teal-300 rounded-lg px-3 py-2 font-mono text-[11px]">
          POST ${esc(callbackUrl)}
          <span class="block text-[10px] text-slate-400 mt-0.5">Aliases: /api/webhooks/v1/entries/{entry_code}/steps/${esc(step.id)} &bull; /api/webhooks/v2/entries/{entry_code}/steps/${esc(step.id)}</span>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
          <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Custom Webhook Name</label>
            <input data-step-edit="webhookName" data-form-id="${form.id}" data-idx="${idx}" value="${esc(step.webhookName || step.name)}" placeholder="e.g., Background Check Callback" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white" />
          </div>
          <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">API Key (X-Webhook-Key)</label>
            <input data-step-edit="apiKey" data-form-id="${form.id}" data-idx="${idx}" value="${esc(step.apiKey)}" class="w-full px-2.5 py-1.5 text-xs font-mono border border-slate-300 rounded-lg bg-white" />
          </div>
          <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">API Secret (X-Webhook-Secret / HMAC)</label>
            <input data-step-edit="apiSecret" data-form-id="${form.id}" data-idx="${idx}" value="${esc(step.apiSecret)}" class="w-full px-2.5 py-1.5 text-xs font-mono border border-slate-300 rounded-lg bg-white" />
          </div>
        </div>
        <div>
          <label class="block text-[11px] font-semibold text-slate-600 mb-1">Update Entry Field Mapping (one <code>form_field=incoming.nested.param</code> per line)</label>
          <textarea rows="3" data-step-edit="fieldMapping" data-form-id="${form.id}" data-idx="${idx}" placeholder="hr_notes=result.summary&#10;background_status=verification.status" class="w-full px-2.5 py-1.5 text-xs font-mono border border-slate-300 rounded-lg bg-white">${esc(step.fieldMapping)}</textarea>
        </div>
        <div class="flex flex-wrap gap-4 pt-1">
          <label class="flex items-center gap-1.5 text-xs font-medium text-slate-700 cursor-pointer">
            <input type="checkbox" data-step-bool="requireHttps" data-form-id="${form.id}" data-idx="${idx}" ${step.requireHttps ? 'checked' : ''} /> Require HTTPS/SSL in Production
          </label>
          <label class="flex items-center gap-1.5 text-xs font-medium text-slate-700 cursor-pointer">
            <input type="checkbox" data-step-bool="validateRules" data-form-id="${form.id}" data-idx="${idx}" ${step.validateRules ? 'checked' : ''} /> Enforce Business-Rule Validation on Update
          </label>
        </div>
      </div>
    `;
  }

  if (step.type === 'form_submission') {
    return `
      <div class="bg-amber-50/50 border border-amber-200 rounded-lg p-4 space-y-3">
        <h4 class="text-xs font-bold uppercase tracking-wider text-amber-900">Form Connector (Wait for Linked Form Submission)</h4>
        ${roleCheckboxes}
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Target Linked Form</label>
            <select data-step-edit="targetFormSlug" data-form-id="${form.id}" data-idx="${idx}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">
              ${data.forms.map((f) => `<option value="${esc(f.slug)}" ${step.targetFormSlug === f.slug ? 'selected' : ''}>${esc(f.name)} (/forms/${esc(f.slug)})</option>`).join('')}
            </select>
          </div>
          <div>
            <label class="block text-[11px] font-semibold text-slate-600 mb-1">Submission Instructions</label>
            <input data-step-edit="instructions" data-form-id="${form.id}" data-idx="${idx}" value="${esc(step.instructions)}" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white" />
          </div>
        </div>
      </div>
    `;
  }

  if (step.type === 'update_status') {
    return `
      <div class="bg-slate-50 border border-slate-200 rounded-lg p-4">
        <label class="block text-[11px] font-semibold text-slate-600 mb-1">Target Entry / Application Status</label>
        <input data-step-edit="targetStatus" data-form-id="${form.id}" data-idx="${idx}" value="${esc(step.targetStatus)}" placeholder="e.g., offer_approved, hired, approved" class="w-full md:w-80 px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white" />
      </div>
    `;
  }

  if (step.type === 'create_user' || step.type === 'update_user') {
    return `
      <div class="bg-slate-50 border border-slate-200 rounded-lg p-4">
        <label class="block text-[11px] font-semibold text-slate-600 mb-1">Target HRMS Role to Assign</label>
        <select data-step-edit="targetRoleSlug" data-form-id="${form.id}" data-idx="${idx}" class="w-full md:w-80 px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">
          ${data.roles.map((r) => `<option value="${esc(r.slug)}" ${step.targetRoleSlug === r.slug ? 'selected' : ''}>${esc(r.name)}</option>`).join('')}
        </select>
      </div>
    `;
  }

  return `
    <div class="bg-slate-50 border border-slate-200 rounded-lg p-4">
      <label class="block text-[11px] font-semibold text-slate-600 mb-1">Custom Action Instructions / Business Hook</label>
      <input data-step-edit="instructions" data-form-id="${form.id}" data-idx="${idx}" value="${esc(step.instructions)}" placeholder="Describe automated business logic executed at this step" class="w-full px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white" />
    </div>
  `;
}

export function renderFormSubmitView(
  data: AppData,
  formId: number,
  parentEntryId: number | null,
  lastConfirmation: FormConfirmationResult | null,
  previewQueryStr = ''
): string {
  const form = data.forms.find((f) => f.id === formId) ?? data.forms[0];
  if (!form) return `<div class="bg-white p-6 rounded-xl border">Form not found.</div>`;

  const parentEntry = parentEntryId ? data.formEntries.find((e) => e.id === parentEntryId) : undefined;
  const prefills = resolveFormQueryPrefill(form, previewQueryStr, parentEntry?.data ?? {});

  if (lastConfirmation) {
    return `
      <div class="max-w-2xl mx-auto space-y-5">
        <div class="bg-white rounded-2xl border border-emerald-200 shadow-sm p-8 space-y-5">
          <div class="flex items-center gap-3">
            <div class="w-11 h-11 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center font-bold text-lg">&#10003;</div>
            <div>
              <p class="text-xs font-bold uppercase tracking-wider text-emerald-700">${esc(lastConfirmation.name)}</p>
              <h1 class="text-xl font-bold text-slate-900">${esc(lastConfirmation.formName)} Submitted</h1>
            </div>
          </div>

          <div class="bg-slate-50 border border-slate-200 rounded-xl p-4 text-sm text-slate-700 ${lastConfirmation.disableAutoFormat ? '' : 'whitespace-pre-line'}">
            ${esc(lastConfirmation.message)}
          </div>

          ${
            lastConfirmation.redirectUrl
              ? `
            <div class="bg-blue-50 border border-blue-200 rounded-xl p-3 text-xs text-blue-900">
              <strong>Configured ${lastConfirmation.type === 'page' ? 'Page Redirect' : 'External Redirect'} Target:</strong>
              <div class="font-mono mt-1 break-all">${esc(lastConfirmation.redirectUrl)}</div>
            </div>
          `
              : ''
          }

          <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100">
            <span class="text-xs font-mono text-slate-500">Entry Code: <strong>${esc(lastConfirmation.entryCode)}</strong></span>
            <div class="flex items-center gap-2">
              <button type="button" data-action="open-form-submit" data-form-id="${form.id}"
                class="px-3.5 py-2 rounded-lg border border-slate-300 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                Submit Another
              </button>
              <button type="button" data-action="open-workflow-detail" data-entry-id="${lastConfirmation.entryId}"
                class="px-4 py-2 rounded-lg brand-btn-primary text-xs font-semibold">
                View Workflow Details &rarr;
              </button>
            </div>
          </div>
        </div>
      </div>
    `;
  }

  const hiddenFields = form.fields.filter((f) => f.hidden && f.type !== 'file');
  const visibleFields = form.fields.filter((f) => !f.hidden);
  const sampleQuery = form.fields
    .filter((f) => f.allowPrefill !== false && f.type !== 'file')
    .slice(0, 3)
    .map((f) => `${(f.paramName || f.key).trim() || f.key}=${encodeURIComponent(f.defaultValue || `sample_${f.key}`)}`)
    .join('&');

  return `
    <div class="max-w-3xl mx-auto space-y-5">
      <div class="flex items-center justify-between">
        <div>
          <button type="button" data-action="go-view" data-view="workflows_dashboard" class="text-xs font-semibold text-blue-600 hover:underline">&larr; Back to Workflow Dashboard</button>
          <h1 class="text-2xl font-bold text-slate-900 mt-1">${esc(form.name)}</h1>
          <p class="text-sm text-slate-500">${esc(form.description)}</p>
        </div>
        <button type="button" data-action="open-form-settings" data-form-id="${form.id}" data-tab="workflow"
          class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50">
          Configure Form & Workflow
        </button>
      </div>

      ${
        form.submissionSettings?.allowQueryPrefill !== false
          ? `<form id="preview-query-prefill-form" class="bg-slate-50 border border-slate-200 rounded-xl p-3.5 flex flex-wrap items-center gap-2">
              <span class="text-xs font-semibold text-slate-700">URL Query Prefill Tester:</span>
              <input type="text" name="queryStr" value="${esc(previewQueryStr)}" placeholder="?${esc(sampleQuery || 'email=user@company.com')}" class="flex-1 min-w-[200px] px-3 py-1.5 text-xs font-mono border border-slate-300 rounded-lg bg-white" />
              <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-900 text-white text-xs font-semibold">Apply Query Params</button>
              ${sampleQuery ? `<button type="button" data-action="apply-sample-query" data-query="?${esc(sampleQuery)}" class="px-2.5 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-medium text-slate-700 hover:bg-slate-100">Use Sample</button>` : ''}
            </form>`
          : ''
      }

      ${
        parentEntry
          ? `
        <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 text-xs text-amber-900">
          <strong>Form Connector Active:</strong> Submitting this form will automatically complete the waiting step on parent workflow entry <strong class="font-mono">${esc(parentEntry.entryCode)}</strong> (${esc(parentEntry.submitterName)}). Matching fields have been pre-populated.
        </div>
      `
          : ''
      }

      <form id="dynamic-hrms-submit-form" data-form-id="${form.id}" data-parent-entry-id="${parentEntryId ?? ''}" class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-4">
        ${hiddenFields
          .map((field) => `<input type="hidden" name="${esc(field.key)}" value="${esc(prefills[field.key] ?? '')}" />`)
          .join('')}
        <div class="grid grid-cols-1 md:grid-cols-12 gap-4">
          ${visibleFields
            .map((field) => {
              const prefill = prefills[field.key] ?? '';
              const colSpanClass = getFieldColSpanClass(field);
              const reqAttr = field.required ? 'required' : '';
              let inputHtml = '';
              if (field.type === 'textarea') {
                inputHtml = `<textarea name="${esc(field.key)}" rows="3" ${reqAttr} class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg">${esc(prefill)}</textarea>`;
              } else if (field.type === 'select') {
                const opts = field.options
                  .split(',')
                  .map((o) => o.trim())
                  .filter(Boolean);
                inputHtml = `<select name="${esc(field.key)}" ${reqAttr} class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg">
                  <option value="">-- Select --</option>
                  ${opts.map((o) => `<option value="${esc(o)}" ${prefill === o ? 'selected' : ''}>${esc(o)}</option>`).join('')}
                </select>`;
              } else if (field.type === 'checkbox') {
                inputHtml = `<label class="flex items-center gap-2 text-sm text-slate-700 pt-1">
                  <input type="checkbox" name="${esc(field.key)}" value="Yes" ${prefill === 'Yes' ? 'checked' : ''} ${reqAttr} />
                  <span>Yes / Confirmed</span>
                </label>`;
              } else if (field.type === 'file') {
                const allowedExts = getSafeAllowedExtensions(field.options);
                const acceptAttr = allowedExts.map((ext) => `.${ext}`).join(',');
                inputHtml = `<input type="file" name="${esc(field.key)}" accept="${esc(acceptAttr)}" ${reqAttr} class="w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-md file:border file:border-slate-300 file:bg-white file:text-slate-700 hover:file:bg-slate-50" />
                  <p class="text-[11px] text-slate-500 mt-1">Accepted: ${esc(allowedExts.join(', ').toUpperCase())} (max 10 MB)</p>`;
              } else {
                const htmlType = field.type === 'phone' ? 'tel' : field.type;
                inputHtml = `<input type="${htmlType}" name="${esc(field.key)}" value="${esc(prefill)}" ${reqAttr} class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg" />`;
              }
              return `
                <div class="${colSpanClass}">
                  <label class="block text-xs font-semibold text-slate-700 mb-1">
                    ${esc(field.label)} ${field.required ? '<span class="text-rose-600">*</span>' : ''}
                  </label>
                  ${inputHtml}
                </div>
              `;
            })
            .join('')}
        </div>

        <div class="flex items-center justify-between pt-4 border-t border-slate-100">
          <span class="text-xs text-slate-500">Triggers ${form.confirmations.filter((c) => c.isActive).length} confirmation rule(s), ${form.notifications.filter((n) => n.isActive).length} email rule(s), and ${form.workflow.steps.filter((s) => s.isActive).length} workflow step(s).</span>
          <button type="submit" class="px-5 py-2.5 rounded-lg brand-btn-primary text-sm font-semibold shadow-sm">
            ${esc(form.submissionSettings.submitButtonLabel || 'Submit Form')}
          </button>
        </div>
      </form>
    </div>
  `;
}

export function renderWorkflowDashboardView(
  data: AppData,
  activeTab: WorkflowDashTab,
  filters: WorkflowStatusFilters
): string {
  const activeRole = getActiveRole(data);
  const inboxEntries = data.formEntries.filter((e) => {
    const isPending = ['pending_approval', 'pending_input', 'waiting_form', 'waiting_webhook'].includes(e.workflowStatus);
    if (!isPending) return false;
    if (activeRole.slug === 'super-admin') return true;
    return e.assignedRoles.includes(activeRole.slug);
  });

  const tabs: { id: WorkflowDashTab; label: string; badge?: number }[] = [
    { id: 'inbox', label: 'Inbox', badge: inboxEntries.length },
    { id: 'submit', label: 'Submit Form', badge: data.forms.filter((f) => f.status === 'active').length },
    { id: 'status', label: 'Status', badge: data.formEntries.length },
    { id: 'activity', label: 'Activity Log' },
    { id: 'reports', label: 'Reports' },
  ];

  let contentHtml = '';

  if (activeTab === 'inbox') {
    contentHtml = `
      <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
          <div>
            <h2 class="text-base font-bold text-slate-900">Pending Tasks for ${esc(activeRole.name)}</h2>
            <p class="text-xs text-slate-500">Approve/reject submissions, complete user input steps, or launch linked Form Connector steps.</p>
          </div>
          <span class="text-xs font-semibold text-slate-500">${inboxEntries.length} pending item${inboxEntries.length === 1 ? '' : 's'}</span>
        </div>
        ${
          inboxEntries.length === 0
            ? `<div class="p-10 text-center text-sm text-slate-500">All caught up! No pending workflow tasks assigned to ${esc(activeRole.name)}.</div>`
            : `<div class="divide-y divide-slate-100">
                ${inboxEntries
                  .map((entry) => {
                    const form = data.forms.find((f) => f.id === entry.formId);
                    const step = form?.workflow.steps.find((s) => s.id === entry.currentStepId);
                    return `
                    <div class="p-4 flex flex-wrap items-center justify-between gap-4 hover:bg-slate-50/70 ${step ? highlightBorderClass(step.highlight) : ''}">
                      <div class="space-y-1">
                        <div class="flex items-center gap-2 flex-wrap">
                          <span class="font-mono text-xs font-bold text-slate-800">${esc(entry.entryCode)}</span>
                          <span class="text-sm font-semibold text-slate-900">${esc(form?.name || 'Form')}</span>
                          ${statusBadge(entry.workflowStatus)}
                        </div>
                        <p class="text-xs text-slate-600">
                          Current Step: <strong>${esc(entry.currentStepName || 'Active Step')}</strong>
                          &middot; Submitter: <strong>${esc(entry.submitterName)}</strong>
                          ${entry.dueDate ? `&middot; Due: <span class="text-amber-700 font-semibold">${esc(entry.dueDate)}</span>` : ''}
                        </p>
                      </div>
                      <button type="button" data-action="open-workflow-detail" data-entry-id="${entry.id}"
                        class="px-3.5 py-2 rounded-lg brand-btn-primary text-xs font-semibold">
                        ${
                          entry.workflowStatus === 'pending_approval'
                            ? 'Review & Approve'
                            : entry.workflowStatus === 'pending_input'
                              ? 'Provide Input'
                              : entry.workflowStatus === 'waiting_webhook'
                                ? 'Deliver Webhook Payload'
                                : 'Complete Linked Form'
                        }
                      </button>
                    </div>
                  `;
                  })
                  .join('')}
              </div>`
        }
      </div>
    `;
  } else if (activeTab === 'submit') {
    contentHtml = `
      <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
        ${data.forms
          .filter((f) => f.status === 'active')
          .map(
            (form) => `
          <div class="bg-white rounded-xl border border-slate-200 p-5 flex flex-col justify-between gap-4">
            <div>
              <span class="px-2 py-0.5 rounded bg-blue-50 text-blue-700 text-[10px] font-bold uppercase">${esc(form.category.replace('_', ' '))}</span>
              <h3 class="text-base font-bold text-slate-900 mt-2">${esc(form.name)}</h3>
              <p class="text-xs text-slate-500 mt-1">${esc(form.description)}</p>
              <p class="text-[11px] text-slate-400 mt-3">${form.fields.length} fields &middot; ${form.workflow.steps.length} workflow steps</p>
            </div>
            <button type="button" data-action="open-form-submit" data-form-id="${form.id}"
              class="w-full py-2 rounded-lg brand-btn-primary text-xs font-semibold">
              Open & Submit Form
            </button>
          </div>
        `
          )
          .join('')}
      </div>
    `;
  } else if (activeTab === 'status') {
    const filtered = data.formEntries.filter((e) => {
      if (filters.formId && String(e.formId) !== filters.formId) return false;
      if (filters.status && e.workflowStatus !== filters.status) return false;
      return true;
    });

    contentHtml = `
      <div class="space-y-4">
        <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap items-center justify-between gap-3">
          <div class="flex flex-wrap items-center gap-3">
            <select data-wf-filter="formId" class="px-3 py-1.5 text-xs border border-slate-300 rounded-lg">
              <option value="">All Forms</option>
              ${data.forms.map((f) => `<option value="${f.id}" ${filters.formId === String(f.id) ? 'selected' : ''}>${esc(f.name)}</option>`).join('')}
            </select>
            <select data-wf-filter="status" class="px-3 py-1.5 text-xs border border-slate-300 rounded-lg">
              <option value="">All Workflow Statuses</option>
              <option value="pending_approval" ${filters.status === 'pending_approval' ? 'selected' : ''}>Pending Approval</option>
              <option value="pending_input" ${filters.status === 'pending_input' ? 'selected' : ''}>Pending User Input</option>
              <option value="waiting_form" ${filters.status === 'waiting_form' ? 'selected' : ''}>Waiting Linked Form</option>
              <option value="waiting_webhook" ${filters.status === 'waiting_webhook' ? 'selected' : ''}>Waiting Incoming Webhook</option>
              <option value="completed" ${filters.status === 'completed' ? 'selected' : ''}>Completed</option>
              <option value="rejected" ${filters.status === 'rejected' ? 'selected' : ''}>Rejected</option>
            </select>
          </div>
          <div class="flex items-center gap-4 text-xs font-medium text-slate-600">
            <label class="flex items-center gap-1.5 cursor-pointer">
              <input type="checkbox" data-wf-display="showSubmitter" ${filters.showSubmitter ? 'checked' : ''} /> Show Submitter
            </label>
            <label class="flex items-center gap-1.5 cursor-pointer">
              <input type="checkbox" data-wf-display="showLastUpdated" ${filters.showLastUpdated ? 'checked' : ''} /> Show Last Updated
            </label>
          </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 overflow-x-auto">
          <table class="w-full text-left border-collapse">
            <thead>
              <tr class="bg-slate-50 border-b border-slate-200 text-[11px] uppercase tracking-wider text-slate-500">
                <th class="px-4 py-3">Entry</th>
                <th class="px-4 py-3">Form</th>
                ${filters.showSubmitter ? '<th class="px-4 py-3">Submitter</th>' : ''}
                <th class="px-4 py-3">Attachments</th>
                <th class="px-4 py-3">Current Step</th>
                <th class="px-4 py-3">Status</th>
                ${filters.showLastUpdated ? '<th class="px-4 py-3">Last Updated</th>' : ''}
                <th class="px-4 py-3 text-right">Details</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 text-xs">
              ${filtered
                .map((e) => {
                  const form = data.forms.find((f) => f.id === e.formId);
                  const atts = resolvePreviewEntryAttachments(form, e).filter((a) => a.hasFile);
                  const firstAtt = atts[0];
                  return `
                  <tr class="hover:bg-slate-50/70">
                    <td class="px-4 py-3 font-mono font-bold text-slate-800">${esc(e.entryCode)}</td>
                    <td class="px-4 py-3 font-semibold text-slate-800">${esc(form?.name || 'Form')}</td>
                    ${filters.showSubmitter ? `<td class="px-4 py-3 text-slate-600">${esc(e.submitterName)}<div class="text-[11px] text-slate-400">${esc(e.submitterEmail)}</div></td>` : ''}
                    <td class="px-4 py-3">
                      ${
                        firstAtt
                          ? `<button type="button" data-action="view-workflow-attachment" data-entry-id="${e.id}" data-field="${esc(firstAtt.key)}"
                              class="inline-flex items-center gap-1 text-blue-700 font-medium hover:underline">
                              <span class="font-mono text-[11px] truncate max-w-[140px]">${esc(firstAtt.filename)}</span>
                              ${atts.length > 1 ? `<span class="text-[10px] text-slate-500">(+${atts.length - 1})</span>` : ''}
                            </button>`
                          : '<span class="text-slate-400">—</span>'
                      }
                    </td>
                    <td class="px-4 py-3 text-slate-700">${esc(e.currentStepName || '—')}</td>
                    <td class="px-4 py-3">${statusBadge(e.workflowStatus)}</td>
                    ${filters.showLastUpdated ? `<td class="px-4 py-3 text-slate-500">${esc(e.updatedAt)}</td>` : ''}
                    <td class="px-4 py-3 text-right">
                      <button type="button" data-action="open-workflow-detail" data-entry-id="${e.id}" class="text-blue-600 font-semibold hover:underline">Open &rarr;</button>
                    </td>
                  </tr>
                `;
                })
                .join('')}
            </tbody>
          </table>
        </div>
      </div>
    `;
  } else if (activeTab === 'activity') {
    contentHtml = `
      <div class="bg-white rounded-xl border border-slate-200 overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100">
          <h2 class="text-base font-bold text-slate-900">Global Workflow Activity Trail</h2>
          <p class="text-xs text-slate-500">Every form submission, conditional confirmation, notification email, approval decision, webhook call, and linked form execution.</p>
        </div>
        <div class="divide-y divide-slate-100">
          ${data.workflowActivities
            .slice(0, 40)
            .map((a) => {
              const dot =
                a.status === 'success'
                  ? 'bg-emerald-500'
                  : a.status === 'error'
                    ? 'bg-rose-500'
                    : a.status === 'warning'
                      ? 'bg-amber-500'
                      : 'bg-blue-500';
              return `
              <div class="p-4 flex items-start justify-between gap-4 hover:bg-slate-50/50">
                <div class="flex items-start gap-3">
                  <span class="w-2.5 h-2.5 rounded-full ${dot} mt-1.5 shrink-0"></span>
                  <div>
                    <div class="flex items-center gap-2 flex-wrap">
                      <button type="button" data-action="open-workflow-detail" data-entry-id="${a.entryId}" class="font-mono text-xs font-bold text-blue-700 hover:underline">${esc(a.entryCode)}</button>
                      <span class="text-xs font-bold text-slate-900">${esc(a.formName)}</span>
                      <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-semibold">${esc(a.stepName)}</span>
                    </div>
                    <p class="text-xs text-slate-600 mt-1">${esc(a.notes)}</p>
                    <p class="text-[11px] text-slate-400 mt-0.5">By ${esc(a.actorName)} &middot; ${esc(a.timestamp)}</p>
                  </div>
                </div>
              </div>
            `;
            })
            .join('')}
        </div>
      </div>
    `;
  } else {
    // Reports
    const total = data.formEntries.length;
    const completed = data.formEntries.filter((e) => e.workflowStatus === 'completed').length;
    const rejected = data.formEntries.filter((e) => e.workflowStatus === 'rejected').length;
    const active = total - completed - rejected;
    const completionRate = total > 0 ? Math.round((completed / total) * 100) : 0;

    contentHtml = `
      <div class="space-y-5">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          <div class="bg-white rounded-xl border border-slate-200 p-4">
            <p class="text-xs font-semibold uppercase text-slate-500">Total Workflow Entries</p>
            <p class="text-2xl font-bold text-slate-900 mt-1">${total}</p>
          </div>
          <div class="bg-white rounded-xl border border-slate-200 p-4">
            <p class="text-xs font-semibold uppercase text-slate-500">Completion Rate</p>
            <p class="text-2xl font-bold text-emerald-600 mt-1">${completionRate}%</p>
          </div>
          <div class="bg-white rounded-xl border border-slate-200 p-4">
            <p class="text-xs font-semibold uppercase text-slate-500">Active / Pending</p>
            <p class="text-2xl font-bold text-amber-600 mt-1">${active}</p>
          </div>
          <div class="bg-white rounded-xl border border-slate-200 p-4">
            <p class="text-xs font-semibold uppercase text-slate-500">Rejected</p>
            <p class="text-2xl font-bold text-rose-600 mt-1">${rejected}</p>
          </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200 p-5">
          <h3 class="text-sm font-bold text-slate-900 mb-3">Performance by Form</h3>
          <div class="space-y-3">
            ${data.forms
              .map((form) => {
                const entries = data.formEntries.filter((e) => e.formId === form.id);
                const comp = entries.filter((e) => e.workflowStatus === 'completed').length;
                const pct = entries.length > 0 ? Math.round((comp / entries.length) * 100) : 0;
                return `
                <div class="border border-slate-100 rounded-lg p-3">
                  <div class="flex items-center justify-between text-xs mb-1.5">
                    <span class="font-bold text-slate-800">${esc(form.name)}</span>
                    <span class="text-slate-500">${entries.length} entries &middot; ${comp} completed (${pct}%)</span>
                  </div>
                  <div class="w-full h-2 rounded-full bg-slate-100 overflow-hidden">
                    <div class="h-full bg-emerald-500 rounded-full" style="width: ${pct}%"></div>
                  </div>
                </div>
              `;
              })
              .join('')}
          </div>
        </div>
      </div>
    `;
  }

  return `
    <div class="space-y-5">
      <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
          <h1 class="text-2xl font-bold text-slate-900">Workflow Dashboard</h1>
          <p class="text-sm text-slate-500 mt-1">Process pending approvals & user inputs, submit forms, monitor workflow status, inspect activity logs, and review reports.</p>
        </div>
        <button type="button" data-action="go-view" data-view="forms"
          class="px-3.5 py-2 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50">
          Manage Forms & Workflows
        </button>
      </div>

      <div class="flex flex-wrap gap-1.5 border-b border-slate-200 pb-2">
        ${tabs
          .map(
            (t) => `
          <button type="button" data-action="switch-wf-tab" data-tab="${t.id}"
            class="px-3.5 py-2 rounded-lg text-xs font-semibold transition ${
              activeTab === t.id
                ? 'brand-btn-primary shadow-sm'
                : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-50'
            }">
            ${t.label} ${t.badge !== undefined ? `<span class="ml-1 px-1.5 py-0.5 rounded-full text-[10px] ${activeTab === t.id ? 'bg-white/20' : 'bg-slate-100 text-slate-700'}">${t.badge}</span>` : ''}
          </button>
        `
          )
          .join('')}
      </div>

      ${contentHtml}
    </div>
  `;
}

export function renderWorkflowDetailView(data: AppData, entryId: number): string {
  const entry = data.formEntries.find((e) => e.id === entryId);
  if (!entry) {
    return `<div class="bg-white p-6 rounded-xl border border-slate-200 text-sm text-slate-600">Workflow entry not found.</div>`;
  }
  const form = data.forms.find((f) => f.id === entry.formId);
  const currentStep = form?.workflow.steps.find((s) => s.id === entry.currentStepId);
  const activities = data.workflowActivities.filter((a) => a.entryId === entry.id);
  const attachmentItems = resolvePreviewEntryAttachments(form, entry);
  const attachmentByKey = new Map<string, PreviewAttachmentItem>(attachmentItems.map((a) => [a.key, a]));
  const uploadedAttachments = attachmentItems.filter((a) => a.hasFile);

  const attachedFilesQuickBox =
    uploadedAttachments.length > 0
      ? `<div class="bg-white border border-slate-200 rounded-lg p-3 space-y-2">
          <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500">Attached Files (${uploadedAttachments.length})</div>
          ${uploadedAttachments
            .map(
              (att) => `
            <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
              <div class="min-w-0">
                <span class="font-semibold text-slate-800">${esc(att.label)}:</span>
                <span class="font-mono text-[11px] text-slate-600 truncate">${esc(att.filename)}</span>
              </div>
              <div class="flex items-center gap-1.5 shrink-0">
                <button type="button" data-action="view-workflow-attachment" data-entry-id="${entry.id}" data-field="${esc(att.key)}"
                  class="px-2.5 py-1 rounded border border-blue-200 bg-blue-50 text-[11px] font-semibold text-blue-700 hover:bg-blue-100">
                  View
                </button>
                <button type="button" data-action="download-workflow-attachment" data-entry-id="${entry.id}" data-field="${esc(att.key)}"
                  class="px-2.5 py-1 rounded border border-slate-300 bg-white text-[11px] font-medium text-slate-700 hover:bg-slate-100">
                  Download
                </button>
              </div>
            </div>
          `
            )
            .join('')}
        </div>`
      : '';

  let actionPanelHtml = '';
  if (currentStep && entry.workflowStatus === 'pending_approval') {
    const editableDefs = form?.fields.filter((f) => currentStep.editableFields.includes(f.key)) ?? [];
    actionPanelHtml = `
      <form id="wf-approval-action-form" data-entry-id="${entry.id}" class="bg-blue-50/60 border-2 border-blue-200 rounded-xl p-5 space-y-4">
        <div>
          <span class="text-[11px] font-bold uppercase tracking-wider text-blue-700">Approval Required</span>
          <h3 class="text-base font-bold text-slate-900 mt-0.5">${esc(currentStep.name)}</h3>
          ${currentStep.instructions ? `<p class="text-xs text-slate-600 mt-1">${esc(currentStep.instructions)}</p>` : ''}
        </div>
        ${attachedFilesQuickBox}
        ${
          editableDefs.length > 0
            ? `<div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                ${editableDefs
                  .map((f) => {
                    const curAtt = attachmentByKey.get(f.key);
                    return `
                  <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">${esc(f.label)} (Editable)</label>
                    ${
                      f.type === 'file'
                        ? `<input type="file" name="field__${esc(f.key)}" accept="${esc(getSafeAllowedExtensions(f.options).map((e) => `.${e}`).join(','))}" class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border file:border-slate-300 file:bg-white" />
                           ${
                             curAtt && curAtt.hasFile
                               ? `<div class="flex items-center justify-between gap-2 mt-1.5 text-[11px] bg-white border border-slate-200 rounded px-2.5 py-1.5">
                                    <span class="font-mono text-slate-700 truncate">${esc(curAtt.filename)}</span>
                                    <span class="flex items-center gap-2 shrink-0">
                                      <button type="button" data-action="view-workflow-attachment" data-entry-id="${entry.id}" data-field="${esc(f.key)}" class="text-blue-700 font-semibold hover:underline">View</button>
                                      <button type="button" data-action="download-workflow-attachment" data-entry-id="${entry.id}" data-field="${esc(f.key)}" class="text-slate-700 font-medium hover:underline">Download</button>
                                    </span>
                                  </div>`
                               : ''
                           }`
                        : `<input name="field__${esc(f.key)}" value="${esc(entry.data[f.key] ?? '')}" class="w-full px-3 py-1.5 text-xs border border-slate-300 rounded-lg bg-white" />`
                    }
                  </div>
                `;
                  })
                  .join('')}
              </div>`
            : ''
        }
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Approval / Rejection Comments ${currentStep.requireComments ? '<span class="text-rose-600">*</span>' : ''}</label>
          <textarea name="comments" rows="2" ${currentStep.requireComments ? 'required' : ''} placeholder="Add decision notes for the audit log..." class="w-full px-3 py-2 text-xs border border-slate-300 rounded-lg bg-white"></textarea>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <button type="submit" data-decision="approved" class="px-4 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold">
            Approve & Route Next
          </button>
          <button type="submit" data-decision="rejected" class="px-4 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold">
            Reject Submission
          </button>
        </div>
      </form>
    `;
  } else if (currentStep && entry.workflowStatus === 'pending_input') {
    const editableDefs =
      form?.fields.filter((f) =>
        currentStep.editableFields.length > 0 ? currentStep.editableFields.includes(f.key) : true
      ) ?? [];
    actionPanelHtml = `
      <form id="wf-user-input-form" data-entry-id="${entry.id}" class="bg-indigo-50/60 border-2 border-indigo-200 rounded-xl p-5 space-y-4">
        <div>
          <span class="text-[11px] font-bold uppercase tracking-wider text-indigo-700">User Input Step</span>
          <h3 class="text-base font-bold text-slate-900 mt-0.5">${esc(currentStep.name)}</h3>
          ${currentStep.instructions ? `<p class="text-xs text-slate-600 mt-1">${esc(currentStep.instructions)}</p>` : ''}
        </div>
        ${attachedFilesQuickBox}
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          ${editableDefs
            .map((f) => {
              const curAtt = attachmentByKey.get(f.key);
              return `
            <div class="${f.type === 'textarea' || f.type === 'file' ? 'md:col-span-2' : ''}">
              <label class="block text-xs font-semibold text-slate-700 mb-1">${esc(f.label)}</label>
              ${
                f.type === 'textarea'
                  ? `<textarea name="field__${esc(f.key)}" rows="2" class="w-full px-3 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">${esc(entry.data[f.key] ?? '')}</textarea>`
                  : f.type === 'file'
                    ? `<input type="file" name="field__${esc(f.key)}" accept="${esc(getSafeAllowedExtensions(f.options).map((e) => `.${e}`).join(','))}" class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border file:border-slate-300 file:bg-white" />
                       ${
                         curAtt && curAtt.hasFile
                           ? `<div class="flex items-center justify-between gap-2 mt-1.5 text-[11px] bg-white border border-slate-200 rounded px-2.5 py-1.5">
                                <span class="font-mono text-slate-700 truncate">${esc(curAtt.filename)}</span>
                                <span class="flex items-center gap-2 shrink-0">
                                  <button type="button" data-action="view-workflow-attachment" data-entry-id="${entry.id}" data-field="${esc(f.key)}" class="text-blue-700 font-semibold hover:underline">View</button>
                                  <button type="button" data-action="download-workflow-attachment" data-entry-id="${entry.id}" data-field="${esc(f.key)}" class="text-slate-700 font-medium hover:underline">Download</button>
                                </span>
                              </div>`
                           : ''
                       }`
                    : `<input name="field__${esc(f.key)}" value="${esc(entry.data[f.key] ?? '')}" class="w-full px-3 py-1.5 text-xs border border-slate-300 rounded-lg bg-white" />`
              }
            </div>
          `;
            })
            .join('')}
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Update Note (Optional)</label>
          <input name="note" placeholder="Summary of information updated" class="w-full px-3 py-1.5 text-xs border border-slate-300 rounded-lg bg-white" />
        </div>
        <button type="submit" class="px-4 py-2 rounded-lg brand-btn-primary text-xs font-semibold">
          Save Input & Advance Workflow
        </button>
      </form>
    `;
  } else if (currentStep && entry.workflowStatus === 'waiting_form') {
    const targetForm = data.forms.find((f) => f.slug === currentStep.targetFormSlug);
    actionPanelHtml = `
      <div class="bg-amber-50/70 border-2 border-amber-200 rounded-xl p-5 flex flex-wrap items-center justify-between gap-4">
        <div>
          <span class="text-[11px] font-bold uppercase tracking-wider text-amber-800">Form Connector Waiting</span>
          <h3 class="text-base font-bold text-slate-900 mt-0.5">${esc(currentStep.name)}</h3>
          <p class="text-xs text-slate-600 mt-1">${esc(currentStep.instructions || 'Submit the linked target form to continue this workflow.')}</p>
        </div>
        ${
          targetForm
            ? `<button type="button" data-action="open-form-submit" data-form-id="${targetForm.id}" data-parent-entry-id="${entry.id}"
                class="px-4 py-2 rounded-lg brand-btn-primary text-xs font-semibold">
                Complete "${esc(targetForm.name)}" &rarr;
              </button>`
            : '<span class="text-xs text-rose-600">Target form not found.</span>'
        }
      </div>
    `;
  } else if (currentStep && entry.workflowStatus === 'waiting_webhook') {
    const callbackUrl = `/api/webhooks/entries/${entry.entryCode}/steps/${currentStep.id}`;
    const sampleResumePayload = JSON.stringify(
      {
        status: 'verified',
        result: { summary: 'External verification cleared via webhook callback.' },
      },
      null,
      2
    );
    actionPanelHtml = `
      <form id="wf-incoming-webhook-sim-form" data-entry-id="${entry.id}" class="bg-teal-50/70 border-2 border-teal-200 rounded-xl p-5 space-y-4">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <span class="text-[11px] font-bold uppercase tracking-wider text-teal-800">Paused at Incoming Webhook Step</span>
            <h3 class="text-base font-bold text-slate-900 mt-0.5">${esc(currentStep.name)}</h3>
            <p class="text-xs text-slate-600 mt-1">
              Waiting for an authenticated external HTTP POST. Incoming fields will be mapped, sanitized, merged into this entry, and the workflow will automatically resume.
            </p>
          </div>
          <select name="format" class="px-2.5 py-1.5 text-xs border border-slate-300 rounded-lg bg-white">
            <option value="json">application/json</option>
            <option value="form-urlencoded">application/x-www-form-urlencoded</option>
            <option value="multipart">multipart/form-data</option>
          </select>
        </div>

        <div class="bg-slate-900 text-teal-300 rounded-lg px-3.5 py-2.5 font-mono text-xs space-y-1">
          <div class="break-all">POST ${esc(callbackUrl)}</div>
          <div class="text-[10px] text-slate-400">Headers: X-Webhook-Key: ${esc(currentStep.apiKey || '(not set)')} &bull; X-Webhook-Secret: ${esc(currentStep.apiSecret || '(not set)')} (or HMAC-SHA256 X-Webhook-Signature)</div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">X-Webhook-Key</label>
            <input name="apiKey" value="${esc(currentStep.apiKey)}" class="w-full px-3 py-1.5 text-xs font-mono border border-slate-300 rounded-lg bg-white" />
          </div>
          <div>
            <label class="block text-xs font-semibold text-slate-700 mb-1">X-Webhook-Secret</label>
            <input name="apiSecret" value="${esc(currentStep.apiSecret)}" class="w-full px-3 py-1.5 text-xs font-mono border border-slate-300 rounded-lg bg-white" />
          </div>
        </div>

        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Simulated External Webhook Payload</label>
          <textarea name="payload" rows="4" class="w-full px-3 py-2 text-xs font-mono border border-slate-300 rounded-lg bg-white">${esc(sampleResumePayload)}</textarea>
        </div>

        <button type="submit" class="px-4 py-2 rounded-lg bg-teal-600 hover:bg-teal-700 text-white text-xs font-semibold">
          Deliver Incoming Webhook &amp; Resume Workflow &rarr;
        </button>
      </form>
    `;
  }

  return `
    <div class="space-y-5">
      <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
          <button type="button" data-action="go-view" data-view="workflows_dashboard" class="text-xs font-semibold text-blue-600 hover:underline">&larr; Back to Workflow Dashboard</button>
          <div class="flex items-center gap-3 mt-1 flex-wrap">
            <h1 class="text-2xl font-bold text-slate-900">${esc(entry.entryCode)}</h1>
            ${statusBadge(entry.workflowStatus)}
          </div>
          <p class="text-xs text-slate-500 mt-1">
            Form: <strong>${esc(form?.name || 'Form')}</strong> &middot; Submitter: <strong>${esc(entry.submitterName)}</strong> (${esc(entry.submitterEmail)}) &middot; Created ${esc(entry.createdAt)}
          </p>
        </div>
        <div class="flex items-center gap-2">
          <button type="button" data-action="restart-workflow" data-entry-id="${entry.id}"
            class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50">
            Restart Workflow
          </button>
          ${
            form
              ? `<button type="button" data-action="open-form-settings" data-form-id="${form.id}" data-tab="workflow"
                  class="px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50">
                  Edit Workflow Steps
                </button>`
              : ''
          }
        </div>
      </div>

      ${
        form && form.workflow.steps.length > 0
          ? `
        <div class="bg-white rounded-xl border border-slate-200 p-4">
          <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-3">Workflow Progress</p>
          <div class="flex flex-wrap items-center gap-2">
            ${form.workflow.steps
              .map((s, i) => {
                const isCurrent = s.id === entry.currentStepId;
                const currentIdx = form.workflow.steps.findIndex((x) => x.id === entry.currentStepId);
                const isDone = entry.workflowStatus === 'completed' || (currentIdx >= 0 && i < currentIdx);
                return `
                <div class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-xs font-semibold ${
                  isCurrent
                    ? 'bg-blue-50 border-blue-400 text-blue-800'
                    : isDone
                      ? 'bg-emerald-50 border-emerald-200 text-emerald-700'
                      : 'bg-slate-50 border-slate-200 text-slate-500'
                }">
                  <span>${isDone ? '&#10003;' : i + 1 + '.'}</span>
                  <span>${esc(s.name)}</span>
                </div>
              `;
              })
              .join('')}
          </div>
        </div>
      `
          : ''
      }

      ${actionPanelHtml}

      ${(() => {
        const displayList: Array<{ key: string; label: string; value: string; isFile: boolean }> = [];
        const seenDisp = new Set<string>();
        (form?.fields ?? []).forEach((f) => {
          seenDisp.add(f.key);
          const hasData = Object.prototype.hasOwnProperty.call(entry.data, f.key);
          const att = attachmentByKey.get(f.key);
          if (hasData || f.type === 'file' || att) {
            displayList.push({
              key: f.key,
              label: f.label || f.key,
              value: entry.data[f.key] ?? att?.filename ?? '',
              isFile: f.type === 'file' || Boolean(att),
            });
          }
        });
        Object.entries(entry.data).forEach(([k, v]) => {
          if (!seenDisp.has(k)) {
            const att = attachmentByKey.get(k);
            displayList.push({
              key: k,
              label: att?.label || k.replace(/_/g, ' '),
              value: v,
              isFile: Boolean(att),
            });
          }
        });

        const attachmentsSection =
          attachmentItems.length > 0
            ? `<div class="bg-white rounded-xl border border-slate-200 p-5">
                <div class="flex items-center justify-between gap-2 mb-3">
                  <h3 class="text-sm font-bold text-slate-900">Attachments &amp; Uploaded Files (${attachmentItems.length})</h3>
                  <span class="text-[11px] text-slate-500">${uploadedAttachments.length} available to preview/download</span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                  ${attachmentItems
                    .map(
                      (att) => `
                    <div class="border border-slate-200 rounded-lg p-3.5 bg-slate-50/60 flex flex-col justify-between gap-3">
                      <div class="space-y-1.5">
                        <div class="flex items-center justify-between gap-2">
                          <span class="text-xs font-semibold text-slate-800">${esc(att.label)}</span>
                          ${
                            att.hasFile && att.sizeLabel
                              ? `<span class="text-[11px] font-mono text-slate-500">${esc(att.sizeLabel)}</span>`
                              : !att.hasFile
                                ? '<span class="text-[11px] text-slate-400">Empty</span>'
                                : ''
                          }
                        </div>
                        ${
                          att.hasFile
                            ? `<div class="font-mono text-xs text-slate-700 truncate" title="${esc(att.filename)}">${esc(att.filename)}</div>`
                            : '<div class="text-xs text-slate-400 italic">No file uploaded for this field</div>'
                        }
                        ${
                          att.hasFile && att.meta?.dataUrl && att.meta.mimeType.startsWith('image/')
                            ? `<button type="button" data-action="view-workflow-attachment" data-entry-id="${entry.id}" data-field="${esc(att.key)}" class="block w-full text-left pt-1">
                                <img src="${esc(att.meta.dataUrl)}" alt="${esc(att.filename)}" class="max-h-36 w-full object-contain rounded border border-slate-200 bg-white p-1" />
                              </button>`
                            : ''
                        }
                      </div>
                      ${
                        att.hasFile
                          ? `<div class="flex items-center gap-2 pt-1 border-t border-slate-200">
                              <button type="button" data-action="view-workflow-attachment" data-entry-id="${entry.id}" data-field="${esc(att.key)}"
                                class="flex-1 px-3 py-1.5 rounded border border-blue-200 bg-blue-50 text-xs font-semibold text-blue-700 hover:bg-blue-100">
                                View File
                              </button>
                              <button type="button" data-action="download-workflow-attachment" data-entry-id="${entry.id}" data-field="${esc(att.key)}"
                                class="flex-1 px-3 py-1.5 rounded border border-slate-300 bg-white text-xs font-medium text-slate-700 hover:bg-slate-100">
                                Download
                              </button>
                            </div>`
                          : ''
                      }
                    </div>
                  `
                    )
                    .join('')}
                </div>
              </div>`
            : '';

        return `
      <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <div class="lg:col-span-2 space-y-5">
          <div class="bg-white rounded-xl border border-slate-200 p-5">
            <h3 class="text-sm font-bold text-slate-900 mb-3">Submitted Entry Data</h3>
            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
              ${displayList
                .map((item) => {
                  const att = attachmentByKey.get(item.key);
                  return `
                <div class="bg-slate-50 border border-slate-100 rounded-lg p-3">
                  <dt class="text-[11px] font-semibold text-slate-500 uppercase tracking-wide">${esc(item.label)}</dt>
                  <dd class="text-slate-900 font-medium mt-1 whitespace-pre-wrap">${
                    item.isFile
                      ? att?.hasFile || item.value
                        ? `<div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-mono text-[11px] text-slate-800 truncate">${esc(att?.filename || item.value)}</span>
                            <span class="flex items-center gap-1.5 shrink-0">
                              <button type="button" data-action="view-workflow-attachment" data-entry-id="${entry.id}" data-field="${esc(item.key)}"
                                class="px-2 py-0.5 rounded border border-blue-200 bg-blue-50 text-[11px] font-semibold text-blue-700 hover:bg-blue-100">View</button>
                              <button type="button" data-action="download-workflow-attachment" data-entry-id="${entry.id}" data-field="${esc(item.key)}"
                                class="px-2 py-0.5 rounded border border-slate-300 bg-white text-[11px] font-medium text-slate-700 hover:bg-slate-100">Download</button>
                            </span>
                          </div>`
                        : '<span class="text-xs text-slate-400 italic font-normal">No file uploaded</span>'
                      : esc(item.value || '—')
                  }</dd>
                </div>
              `;
                })
                .join('')}
            </dl>
          </div>
          ${attachmentsSection}
        </div>`;
      })()}

        <div class="bg-white rounded-xl border border-slate-200 p-5">
          <h3 class="text-sm font-bold text-slate-900 mb-3">Approval & Activity History (${activities.length})</h3>
          <div class="space-y-3">
            ${activities
              .map(
                (a) => `
              <div class="border-l-2 ${
                a.status === 'success'
                  ? 'border-emerald-400'
                  : a.status === 'error'
                    ? 'border-rose-400'
                    : a.status === 'warning'
                      ? 'border-amber-400'
                      : 'border-blue-400'
              } pl-3 py-0.5">
                <div class="text-xs font-bold text-slate-800">${esc(a.stepName)}</div>
                <div class="text-xs text-slate-600 mt-0.5">${esc(a.notes)}</div>
                <div class="text-[10px] text-slate-400 mt-0.5">${esc(a.actorName)} &middot; ${esc(a.timestamp)}</div>
              </div>
            `
              )
              .join('')}
          </div>
        </div>
      </div>
    </div>
  `;
}
