export type ConditionOperator =
  | 'is'
  | 'is_not'
  | 'contains'
  | 'not_contains'
  | 'greater_than'
  | 'less_than'
  | 'not_empty'
  | 'empty';

export interface ConditionRule {
  enabled: boolean;
  field: string;
  operator: ConditionOperator;
  value: string;
}

export type FormFieldWidth = 'full' | '1/2' | '1/3' | '1/4';

export const FORM_FIELD_WIDTH_OPTIONS: Array<{ value: FormFieldWidth; label: string }> = [
  { value: 'full', label: 'Full Width' },
  { value: '1/2', label: '1/2 Width' },
  { value: '1/3', label: '1/3 Width' },
  { value: '1/4', label: '1/4 Width' },
];

export interface FormFieldDef {
  key: string;
  label: string;
  type: 'text' | 'email' | 'phone' | 'textarea' | 'select' | 'number' | 'date' | 'url' | 'checkbox' | 'file';
  required: boolean;
  options: string;
  defaultValue: string;
  width?: FormFieldWidth;
  hidden?: boolean;
  allowPrefill?: boolean;
  paramName?: string;
}

export function normalizeFieldWidth(
  rawWidth: unknown,
  fieldType: FormFieldDef['type'] = 'text',
  isMobileOtp = false
): FormFieldWidth {
  if (rawWidth === 'full' || rawWidth === '1/2' || rawWidth === '1/3' || rawWidth === '1/4') {
    return rawWidth;
  }
  return fieldType === 'textarea' || fieldType === 'file' || isMobileOtp ? 'full' : '1/2';
}

export function getFieldColSpanClass(field: FormFieldDef, isMobileOtp = false): string {
  const width = normalizeFieldWidth(field.width, field.type, isMobileOtp);
  switch (width) {
    case 'full':
      return 'md:col-span-12';
    case '1/3':
      return 'md:col-span-4';
    case '1/4':
      return 'md:col-span-3';
    case '1/2':
    default:
      return 'md:col-span-6';
  }
}

export const SAFE_UPLOAD_EXTENSIONS = [
  'pdf',
  'doc',
  'docx',
  'txt',
  'rtf',
  'csv',
  'xls',
  'xlsx',
  'png',
  'jpg',
  'jpeg',
  'webp',
  'zip',
];

export const DEFAULT_UPLOAD_EXTENSIONS = ['pdf', 'doc', 'docx', 'png', 'jpg', 'jpeg', 'webp', 'csv', 'xlsx', 'txt'];

export function getSafeAllowedExtensions(optionsRaw: string): string[] {
  const parsed = String(optionsRaw ?? '')
    .toLowerCase()
    .split(',')
    .map((s) => s.trim().replace(/^\.+/, ''))
    .filter(Boolean);
  const safe = parsed.filter((ext) => SAFE_UPLOAD_EXTENSIONS.includes(ext));
  return safe.length > 0 ? safe : DEFAULT_UPLOAD_EXTENSIONS;
}

export interface FormConfirmationRule {
  id: string;
  name: string;
  isDefault: boolean;
  isActive: boolean;
  type: 'text' | 'page' | 'redirect';
  message: string;
  pageRoute: string;
  redirectUrl: string;
  queryString: string;
  disableAutoFormat: boolean;
  condition: ConditionRule;
}

export interface FormNotificationRule {
  id: string;
  name: string;
  isActive: boolean;
  event: 'form_submitted' | 'workflow_completed' | 'entry_updated';
  sendToType: 'email' | 'field' | 'role';
  sendToEmail: string;
  sendToField: string;
  sendToRole: string;
  fromName: string;
  fromEmail: string;
  replyTo: string;
  cc: string;
  bcc: string;
  subject: string;
  message: string;
  attachFiles: boolean;
  disableAutoFormat: boolean;
  condition: ConditionRule;
}

export type AutomationStepType =
  | 'approval'
  | 'user_input'
  | 'notification'
  | 'outgoing_webhook'
  | 'incoming_webhook'
  | 'form_submission'
  | 'update_status'
  | 'create_user'
  | 'update_user'
  | 'custom_action';

export interface IncomingWebhookConfig {
  id: string;
  name: string;
  isActive: boolean;
  apiVersion: 'rest' | 'v1' | 'v2';
  apiKey: string;
  apiSecret: string;
  requireHttps: boolean;
  validateRules: boolean;
  fieldMapping: string; // form_field=incoming.nested.param per line
}

export type StepHighlight = 'none' | 'blue' | 'emerald' | 'amber' | 'rose' | 'violet' | 'slate';

export interface AutomationWorkflowStep {
  id: string;
  name: string;
  description: string;
  type: AutomationStepType;
  highlight: StepHighlight;
  isActive: boolean;
  condition: ConditionRule;
  schedule: {
    enabled: boolean;
    delayValue: number;
    delayUnit: 'minutes' | 'hours' | 'days';
  };
  dueDays: number | null;
  expiration: {
    enabled: boolean;
    days: number;
    action: 'expire_step' | 'mark_rejected' | 'route_next';
  };
  nextStep: string; // 'next' | 'complete' | step.id
  // Approval & User Input & Form Submission
  assigneeRoles: string[];
  dynamicAssigneeField: string;
  instructions: string;
  editableFields: string[];
  requiredFields: string[];
  approvalRouting: string;
  rejectionRouting: string;
  approvalConfirmation: string;
  rejectionConfirmation: string;
  requireComments: boolean;
  allowResubmission: boolean;
  confirmationMessage: string;
  sendEmailNotification: boolean;
  // Notification step
  sendToType: 'email' | 'field' | 'role';
  sendToEmail: string;
  sendToField: string;
  sendToRole: string;
  cc: string;
  replyTo: string;
  subject: string;
  message: string;
  // Outgoing & Incoming webhook
  requestUrl: string;
  httpMethod: 'POST' | 'PUT' | 'PATCH' | 'GET';
  authType: 'none' | 'bearer' | 'api_key' | 'basic';
  authToken: string;
  fieldMapping: string; // key=value lines
  webhookName: string;
  apiKey: string;
  apiSecret: string;
  requireHttps: boolean;
  validateRules: boolean;
  // Form connector
  targetFormSlug: string;
  // Status / User actions
  targetStatus: string;
  targetRoleSlug: string;
}

export interface HrmsFormRecord {
  id: number;
  name: string;
  slug: string;
  category: 'recruitment' | 'onboarding' | 'hr_request' | 'custom';
  description: string;
  status: 'active' | 'inactive';
  isSystem: boolean;
  fields: FormFieldDef[];
  submissionSettings: {
    requireAuth: boolean;
    requireMobileOtp: boolean;
    allowResubmission: boolean;
    savePartialEnabled: boolean;
    allowQueryPrefill?: boolean;
    maxEntries: number | null;
    submitButtonLabel: string;
  };
  dashboardDisplay: {
    showSubmitter: boolean;
    showLastUpdated: boolean;
    displayedFields: string[];
  };
  confirmations: FormConfirmationRule[];
  notifications: FormNotificationRule[];
  incomingWebhooks: IncomingWebhookConfig[];
  workflow: {
    workflowName: string;
    description: string;
    isActive: boolean;
    steps: AutomationWorkflowStep[];
  };
}

export type EntryWorkflowStatus =
  | 'in_progress'
  | 'pending_approval'
  | 'pending_input'
  | 'waiting_form'
  | 'waiting_webhook'
  | 'completed'
  | 'rejected'
  | 'expired';

export interface WorkflowActivityRecord {
  id: number;
  entryId: number;
  entryCode: string;
  formName: string;
  stepName: string;
  eventType: string;
  actorName: string;
  status: 'info' | 'success' | 'warning' | 'error';
  notes: string;
  timestamp: string;
}

export interface FormAttachmentMeta {
  name: string;
  sizeLabel: string;
  mimeType: string;
  dataUrl: string;
}

export function createSampleAttachmentDataUrl(title: string, subtitle: string): string {
  const clean = (s: string) =>
    String(s ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .slice(0, 90);
  const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="760" height="520" viewBox="0 0 760 520">
    <rect width="760" height="520" fill="#f8fafc"/>
    <rect x="40" y="36" width="680" height="448" rx="10" fill="#ffffff" stroke="#cbd5e1" stroke-width="2"/>
    <rect x="40" y="36" width="680" height="68" rx="10" fill="#1e293b"/>
    <text x="68" y="76" font-family="system-ui, -apple-system, sans-serif" font-size="20" font-weight="700" fill="#ffffff">${clean(title)}</text>
    <text x="68" y="138" font-family="system-ui, -apple-system, sans-serif" font-size="14" font-weight="600" fill="#334155">${clean(subtitle)}</text>
    <line x1="68" y1="164" x2="692" y2="164" stroke="#e2e8f0" stroke-width="1.5"/>
    <rect x="68" y="190" width="580" height="14" rx="4" fill="#e2e8f0"/>
    <rect x="68" y="218" width="510" height="14" rx="4" fill="#e2e8f0"/>
    <rect x="68" y="246" width="550" height="14" rx="4" fill="#e2e8f0"/>
    <rect x="68" y="294" width="624" height="84" rx="6" fill="#f1f5f9" stroke="#cbd5e1"/>
    <text x="86" y="328" font-family="ui-monospace, monospace" font-size="13" fill="#475569">Document verified &amp; attached to HRMS Workflow Entry</text>
    <text x="86" y="352" font-family="ui-monospace, monospace" font-size="12" fill="#64748b">Use the Download button above to save a local copy.</text>
    <rect x="68" y="406" width="320" height="12" rx="4" fill="#cbd5e1"/>
    <rect x="68" y="430" width="240" height="12" rx="4" fill="#cbd5e1"/>
  </svg>`;
  return `data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg)}`;
}

export interface FormEntryRecord {
  id: number;
  entryCode: string;
  formId: number;
  parentEntryId: number | null;
  submitterName: string;
  submitterEmail: string;
  data: Record<string, string>;
  attachments?: Record<string, FormAttachmentMeta>;
  workflowStatus: EntryWorkflowStatus;
  currentStepId: string | null;
  currentStepName: string | null;
  currentStepType: AutomationStepType | null;
  assignedRoles: string[];
  dueDate: string | null;
  createdAt: string;
  updatedAt: string;
  completedAt: string | null;
}

export const STEP_TYPE_LABELS: Record<AutomationStepType, string> = {
  approval: 'Approval',
  user_input: 'User Input',
  notification: 'Notification',
  outgoing_webhook: 'Outgoing Webhook',
  incoming_webhook: 'Incoming Webhook (Wait & Resume)',
  form_submission: 'Form Submission (Connector)',
  update_status: 'Update Entry / App Status',
  create_user: 'User Registration (Create Staff)',
  update_user: 'Update User Profile',
  custom_action: 'Custom Business Action',
};

export function generateWebhookToken(prefix: string, byteLen = 12): string {
  const bytes = new Uint8Array(byteLen);
  if (typeof crypto !== 'undefined' && crypto.getRandomValues) {
    crypto.getRandomValues(bytes);
  } else {
    for (let i = 0; i < byteLen; i++) bytes[i] = Math.floor(Math.random() * 256);
  }
  return `${prefix}_${Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('')}`;
}

export const STEP_HIGHLIGHT_LABELS: Record<StepHighlight, string> = {
  none: 'No Highlight',
  blue: 'Blue (Review)',
  emerald: 'Emerald (Success)',
  amber: 'Amber (Attention)',
  rose: 'Rose (Critical)',
  violet: 'Violet (Integration)',
  slate: 'Slate (Neutral)',
};

export const CONDITION_OPERATOR_LABELS: Record<ConditionOperator, string> = {
  is: 'is equal to',
  is_not: 'is not equal to',
  contains: 'contains',
  not_contains: 'does not contain',
  greater_than: 'is greater than',
  less_than: 'is less than',
  not_empty: 'is not empty',
  empty: 'is empty',
};

export function createDefaultStep(index: number, overrides: Partial<AutomationWorkflowStep> = {}): AutomationWorkflowStep {
  return {
    id: `step_${index}_${Math.floor(100 + Math.random() * 899)}`,
    name: `Step ${index}`,
    description: '',
    type: 'approval',
    highlight: 'blue',
    isActive: true,
    condition: { enabled: false, field: '', operator: 'is', value: '' },
    schedule: { enabled: false, delayValue: 0, delayUnit: 'hours' },
    dueDays: 3,
    expiration: { enabled: false, days: 7, action: 'expire_step' },
    nextStep: 'next',
    assigneeRoles: ['hr-manager'],
    dynamicAssigneeField: '',
    instructions: 'Review the entry details and complete this workflow step.',
    editableFields: [],
    requiredFields: [],
    approvalRouting: 'next',
    rejectionRouting: 'complete',
    approvalConfirmation: 'Entry approved and routed to the next step.',
    rejectionConfirmation: 'Entry rejected.',
    requireComments: false,
    allowResubmission: true,
    confirmationMessage: 'Updated information saved.',
    sendEmailNotification: true,
    sendToType: 'field',
    sendToEmail: '',
    sendToField: 'email',
    sendToRole: 'hr-manager',
    cc: '',
    replyTo: '',
    subject: 'Workflow Update: {form_name} ({entry_code})',
    message: 'Hello {submitter_name},\n\nYour workflow entry {entry_code} has an update.',
    requestUrl: '',
    httpMethod: 'POST',
    authType: 'none',
    authToken: '',
    fieldMapping: 'entry={entry_code}\nname={submitter_name}',
    webhookName: `Webhook Step ${index}`,
    apiKey: generateWebhookToken('whk', 10),
    apiSecret: generateWebhookToken('whs', 14),
    requireHttps: true,
    validateRules: true,
    targetFormSlug: 'candidate-onboarding',
    targetStatus: 'screening',
    targetRoleSlug: 'interviewer',
    ...overrides,
  };
}

export function createSeedForms(companyName: string): HrmsFormRecord[] {
  return [
    {
      id: 1,
      name: 'Job Application Form',
      slug: 'job-application',
      category: 'recruitment',
      description: 'Post-submission confirmations, email notifications, and multi-step workflow triggered on every job application.',
      status: 'active',
      isSystem: true,
      fields: [
        { key: 'full_name', label: 'Full Name', type: 'text', required: true, options: '', defaultValue: '', hidden: false, allowPrefill: true, paramName: 'name' },
        { key: 'email', label: 'Email Address', type: 'email', required: true, options: '', defaultValue: '', hidden: false, allowPrefill: true, paramName: 'email' },
        { key: 'mobile_number', label: 'Mobile Number', type: 'phone', required: true, options: '', defaultValue: '', hidden: false, allowPrefill: true, paramName: 'phone' },
        { key: 'resume', label: 'Resume / CV', type: 'file', required: true, options: 'pdf,doc,docx', defaultValue: '', hidden: false, allowPrefill: false, paramName: '' },
        { key: 'portfolio_url', label: 'Portfolio / LinkedIn URL', type: 'url', required: true, options: '', defaultValue: '', hidden: false, allowPrefill: true, paramName: 'portfolio' },
        { key: 'cover_letter', label: 'Cover Note', type: 'textarea', required: false, options: '', defaultValue: '', hidden: false, allowPrefill: true, paramName: 'note' },
        { key: 'job_title', label: 'Applied Position', type: 'text', required: false, options: '', defaultValue: '', hidden: true, allowPrefill: true, paramName: 'role' },
        { key: 'department', label: 'Department', type: 'select', required: false, options: 'Engineering,People & HR,Operations,Sales', defaultValue: 'Engineering', hidden: true, allowPrefill: true, paramName: 'dept' },
        { key: 'recruiter_notes', label: 'Recruiter Screening Notes', type: 'textarea', required: false, options: '', defaultValue: '', hidden: true, allowPrefill: false, paramName: '' },
        { key: 'proposed_salary', label: 'Proposed Compensation', type: 'text', required: false, options: '', defaultValue: '', hidden: true, allowPrefill: false, paramName: '' },
      ],
      submissionSettings: {
        requireAuth: false,
        requireMobileOtp: true,
        allowResubmission: false,
        savePartialEnabled: false,
        allowQueryPrefill: true,
        maxEntries: null,
        submitButtonLabel: 'Submit Application',
      },
      dashboardDisplay: {
        showSubmitter: true,
        showLastUpdated: true,
        displayedFields: ['job_title', 'department', 'proposed_salary'],
      },
      confirmations: [
        {
          id: 'conf_app_1',
          name: 'Default Application Tracker Message',
          isDefault: true,
          isActive: true,
          type: 'text',
          message: `Thank you {full_name}! Your application for {job_title} at ${companyName} has been logged ({entry_code}).`,
          pageRoute: 'careers_track',
          redirectUrl: '',
          queryString: 'ref={entry_code}',
          disableAutoFormat: false,
          condition: { enabled: false, field: '', operator: 'is', value: '' },
        },
        {
          id: 'conf_app_2',
          name: 'Engineering Fast-Track Confirmation',
          isDefault: false,
          isActive: true,
          type: 'text',
          message: `Welcome {full_name}! Your Engineering application ({entry_code}) is queued for rapid technical screening.`,
          pageRoute: '',
          redirectUrl: '',
          queryString: '',
          disableAutoFormat: false,
          condition: { enabled: true, field: 'department', operator: 'is', value: 'Engineering' },
        },
      ],
      notifications: [
        {
          id: 'notif_app_1',
          name: 'Candidate Receipt Email',
          isActive: true,
          event: 'form_submitted',
          sendToType: 'field',
          sendToEmail: '',
          sendToField: 'email',
          sendToRole: '',
          fromName: `${companyName} Careers`,
          fromEmail: 'hr@company.com',
          replyTo: 'hr@company.com',
          cc: '',
          bcc: '',
          subject: 'Application Received: {job_title} ({entry_code})',
          message: 'Hi {full_name},\n\nWe received your application for {job_title}. Reference: {entry_code}.',
          attachFiles: false,
          disableAutoFormat: false,
          condition: { enabled: false, field: '', operator: 'is', value: '' },
        },
        {
          id: 'notif_app_2',
          name: 'HR Manager Alert',
          isActive: true,
          event: 'form_submitted',
          sendToType: 'role',
          sendToEmail: 'hr@company.com',
          sendToField: '',
          sendToRole: 'hr-manager',
          fromName: `${companyName} HRMS`,
          fromEmail: 'hr@company.com',
          replyTo: '{email}',
          cc: '',
          bcc: '',
          subject: 'New Applicant: {full_name} — {job_title}',
          message: 'Candidate {full_name} applied for {job_title} ({department}).',
          attachFiles: true,
          disableAutoFormat: false,
          condition: { enabled: false, field: '', operator: 'is', value: '' },
        },
      ],
      incomingWebhooks: [
        {
          id: 'wh_ext_ats',
          name: 'External Job Board / ATS Entry Sync',
          isActive: true,
          apiVersion: 'rest',
          apiKey: generateWebhookToken('whk', 10),
          apiSecret: generateWebhookToken('whs', 14),
          requireHttps: true,
          validateRules: true,
          fieldMapping: 'full_name={candidate.first_name} {candidate.last_name}\nemail=candidate.contact.email\nmobile_number=candidate.contact.phone\njob_title=position.title\ndepartment=position.department',
        },
      ],
      workflow: {
        workflowName: 'Recruitment Post-Submission Automation',
        description: 'Recruiter input -> Hiring Manager approval -> Linked Onboarding Form -> Welcome Notification.',
        isActive: true,
        steps: [
          createDefaultStep(1, {
            id: 'step_app_input',
            name: 'HR Recruiter Screening Input',
            description: 'Recruiter adds initial screening summary & proposed salary band.',
            type: 'user_input',
            highlight: 'blue',
            dueDays: 2,
            assigneeRoles: ['hr-manager', 'recruiter'],
            instructions: 'Enter recruiter evaluation notes and proposed compensation band for manager sign-off.',
            editableFields: ['recruiter_notes', 'proposed_salary'],
            requiredFields: ['recruiter_notes'],
            confirmationMessage: 'Screening notes saved and routed to Hiring Manager Approval.',
          }),
          createDefaultStep(2, {
            id: 'step_app_approval',
            name: 'Hiring Manager Offer Approval',
            description: 'Hiring Manager approves offer & triggers Onboarding Form or rejects.',
            type: 'approval',
            highlight: 'amber',
            dueDays: 3,
            expiration: { enabled: true, days: 10, action: 'expire_step' },
            assigneeRoles: ['hiring-manager', 'hr-manager'],
            instructions: 'Review screening notes and proposed package. Approve to launch Candidate Onboarding Form.',
            editableFields: ['proposed_salary'],
            approvalRouting: 'next',
            rejectionRouting: 'complete',
            approvalConfirmation: 'Hiring Manager approved candidate — requesting Candidate Onboarding Form.',
            rejectionConfirmation: 'Candidate rejected at Hiring Manager approval step.',
          }),
          createDefaultStep(3, {
            id: 'step_app_connector',
            name: 'Candidate Onboarding Form Submission',
            description: 'Waits for linked Candidate Onboarding & KYC Form to be submitted.',
            type: 'form_submission',
            highlight: 'violet',
            dueDays: 5,
            assigneeRoles: ['hr-manager'],
            targetFormSlug: 'candidate-onboarding',
            instructions: 'Submit the connected Candidate Onboarding & KYC Form with pre-mapped candidate details.',
          }),
          createDefaultStep(4, {
            id: 'step_app_notify',
            name: 'Send Welcome Email',
            description: 'Automated onboarding welcome email to candidate.',
            type: 'notification',
            highlight: 'emerald',
            dueDays: null,
            nextStep: 'complete',
            sendToType: 'field',
            sendToField: 'email',
            subject: `Welcome to ${companyName}, {full_name}!`,
            message: 'Congratulations {full_name}! Your onboarding workflow is complete.',
          }),
        ],
      },
    },
    {
      id: 2,
      name: 'Candidate Onboarding & KYC Form',
      slug: 'candidate-onboarding',
      category: 'onboarding',
      description: 'Collects start date, workstation preference, and emergency contact. Used standalone or inside Form Connector steps.',
      status: 'active',
      isSystem: true,
      fields: [
        { key: 'full_name', label: 'Employee Full Name', type: 'text', required: true, options: '', defaultValue: '' },
        { key: 'email', label: 'Personal Email', type: 'email', required: true, options: '', defaultValue: '' },
        { key: 'role_title', label: 'Joining Role', type: 'text', required: true, options: '', defaultValue: '' },
        { key: 'start_date', label: 'Start Date', type: 'date', required: true, options: '', defaultValue: '2027-01-12' },
        { key: 'workstation', label: 'Laptop Preference', type: 'select', required: true, options: 'MacBook Pro,Dell XPS Linux,ThinkPad Windows', defaultValue: 'MacBook Pro' },
        { key: 'emergency_contact', label: 'Emergency Contact', type: 'text', required: true, options: '', defaultValue: '' },
      ],
      submissionSettings: {
        requireAuth: false,
        requireMobileOtp: false,
        allowResubmission: true,
        savePartialEnabled: false,
        allowQueryPrefill: true,
        maxEntries: null,
        submitButtonLabel: 'Submit Onboarding Package',
      },
      dashboardDisplay: {
        showSubmitter: true,
        showLastUpdated: true,
        displayedFields: ['role_title', 'start_date', 'workstation'],
      },
      confirmations: [
        {
          id: 'conf_onb_1',
          name: 'Default Onboarding Confirmation',
          isDefault: true,
          isActive: true,
          type: 'text',
          message: 'Thank you {full_name}! Your onboarding package ({entry_code}) for {role_title} has been submitted.',
          pageRoute: '',
          redirectUrl: '',
          queryString: '',
          disableAutoFormat: false,
          condition: { enabled: false, field: '', operator: 'is', value: '' },
        },
      ],
      notifications: [
        {
          id: 'notif_onb_1',
          name: 'IT Hardware Provisioning Alert',
          isActive: true,
          event: 'form_submitted',
          sendToType: 'email',
          sendToEmail: 'it-ops@company.com',
          sendToField: '',
          sendToRole: '',
          fromName: `${companyName} Onboarding`,
          fromEmail: 'hr@company.com',
          replyTo: 'hr@company.com',
          cc: '',
          bcc: '',
          subject: 'Provision {workstation} for {full_name}',
          message: 'Prepare {workstation} for {full_name} starting {start_date}.',
          attachFiles: false,
          disableAutoFormat: false,
          condition: { enabled: false, field: '', operator: 'is', value: '' },
        },
      ],
      incomingWebhooks: [],
      workflow: {
        workflowName: 'Onboarding KYC & HRIS Sync',
        description: 'HR KYC Approval -> Outgoing Webhook to IT/Payroll -> Complete.',
        isActive: true,
        steps: [
          createDefaultStep(1, {
            id: 'step_onb_kyc',
            name: 'HR KYC Verification Approval',
            description: 'HR verifies start date and identity documents.',
            type: 'approval',
            highlight: 'emerald',
            dueDays: 2,
            assigneeRoles: ['hr-manager'],
            instructions: 'Verify start date and workstation selection before syncing with Payroll/IT.',
            editableFields: ['start_date'],
          }),
          createDefaultStep(2, {
            id: 'step_onb_webhook',
            name: 'Sync New Hire to Payroll Webhook',
            description: 'Sends JSON payload with mapped employee fields to external Payroll API.',
            type: 'outgoing_webhook',
            highlight: 'violet',
            dueDays: null,
            nextStep: 'complete',
            requestUrl: 'https://api.payroll-example.com/v1/new-hires',
            httpMethod: 'POST',
            authType: 'bearer',
            authToken: 'demo_token',
            fieldMapping: 'employee_name={full_name}\nemail={email}\nstart_date={start_date}\nlaptop={workstation}',
          }),
        ],
      },
    },
    {
      id: 3,
      name: 'Employee Leave & HR Request Form',
      slug: 'employee-leave-request',
      category: 'hr_request',
      description: 'Internal leave and remote work requests with conditional second-tier HR approval when days > 3.',
      status: 'active',
      isSystem: true,
      fields: [
        { key: 'employee_name', label: 'Employee Name', type: 'text', required: true, options: '', defaultValue: '' },
        { key: 'email', label: 'Work Email', type: 'email', required: true, options: '', defaultValue: '' },
        { key: 'department', label: 'Department', type: 'select', required: true, options: 'Engineering,Operations,People & HR,Sales,Finance', defaultValue: 'Engineering' },
        { key: 'request_type', label: 'Request Type', type: 'select', required: true, options: 'Annual Leave,Sick Leave,Work From Home,Equipment Reimbursement', defaultValue: 'Annual Leave' },
        { key: 'days_requested', label: 'Number of Days', type: 'number', required: true, options: '', defaultValue: '2' },
        { key: 'reason', label: 'Reason / Details', type: 'textarea', required: true, options: '', defaultValue: '' },
      ],
      submissionSettings: {
        requireAuth: false,
        requireMobileOtp: false,
        allowResubmission: true,
        savePartialEnabled: false,
        allowQueryPrefill: true,
        maxEntries: null,
        submitButtonLabel: 'Submit HR Request',
      },
      dashboardDisplay: {
        showSubmitter: true,
        showLastUpdated: true,
        displayedFields: ['request_type', 'days_requested', 'department'],
      },
      confirmations: [
        {
          id: 'conf_lv_1',
          name: 'Extended Leave (>3 Days) Confirmation',
          isDefault: false,
          isActive: true,
          type: 'text',
          message: 'Your {request_type} request for {days_requested} days ({entry_code}) requires both Manager and HR Director approval.',
          pageRoute: '',
          redirectUrl: '',
          queryString: '',
          disableAutoFormat: false,
          condition: { enabled: true, field: 'days_requested', operator: 'greater_than', value: '3' },
        },
        {
          id: 'conf_lv_2',
          name: 'Standard Request Confirmation',
          isDefault: true,
          isActive: true,
          type: 'text',
          message: 'Thanks {employee_name}! Your {request_type} request ({entry_code}) has been routed to your manager.',
          pageRoute: '',
          redirectUrl: '',
          queryString: '',
          disableAutoFormat: false,
          condition: { enabled: false, field: '', operator: 'is', value: '' },
        },
      ],
      notifications: [
        {
          id: 'notif_lv_1',
          name: 'Employee Receipt Notification',
          isActive: true,
          event: 'form_submitted',
          sendToType: 'field',
          sendToEmail: '',
          sendToField: 'email',
          sendToRole: '',
          fromName: `${companyName} People Ops`,
          fromEmail: 'hr@company.com',
          replyTo: 'hr@company.com',
          cc: '',
          bcc: '',
          subject: 'Request Logged: {request_type} ({entry_code})',
          message: 'Hi {employee_name}, your {request_type} request for {days_requested} days is in review.',
          attachFiles: false,
          disableAutoFormat: false,
          condition: { enabled: false, field: '', operator: 'is', value: '' },
        },
      ],
      incomingWebhooks: [],
      workflow: {
        workflowName: 'Multi-Tier Leave & HR Approval',
        description: 'Manager Approval -> Conditional HR Sign-off (>3 days) -> Approval Notification.',
        isActive: true,
        steps: [
          createDefaultStep(1, {
            id: 'step_lv_mgr',
            name: 'Department Manager Approval',
            description: 'First-tier manager review.',
            type: 'approval',
            highlight: 'blue',
            dueDays: 2,
            assigneeRoles: ['hiring-manager', 'hr-manager'],
            instructions: 'Approve or reject this HR request with optional comments.',
            requireComments: true,
          }),
          createDefaultStep(2, {
            id: 'step_lv_hr',
            name: 'HR Sign-Off (Extended > 3 Days)',
            description: 'Runs conditionally only when Number of Days > 3.',
            type: 'approval',
            highlight: 'amber',
            dueDays: 2,
            condition: { enabled: true, field: 'days_requested', operator: 'greater_than', value: '3' },
            assigneeRoles: ['hr-manager'],
            instructions: 'Extended leave (>3 days) requires final HR approval.',
          }),
          createDefaultStep(3, {
            id: 'step_lv_done',
            name: 'Send Final Approval Email',
            description: 'Notifies employee upon final approval.',
            type: 'notification',
            highlight: 'emerald',
            dueDays: null,
            nextStep: 'complete',
            sendToType: 'field',
            sendToField: 'email',
            subject: 'Approved: {request_type} ({entry_code})',
            message: 'Hi {employee_name}, your {request_type} request ({days_requested} days) has been approved!',
          }),
        ],
      },
    },
  ];
}

export function createSeedFormEntries(): { entries: FormEntryRecord[]; activities: WorkflowActivityRecord[] } {
  const entries: FormEntryRecord[] = [
    {
      id: 101,
      entryCode: 'WF-2026-84120',
      formId: 1,
      parentEntryId: null,
      submitterName: 'Priya Nair',
      submitterEmail: 'priya.nair@example.com',
      data: {
        full_name: 'Priya Nair',
        email: 'priya.nair@example.com',
        mobile_number: '+14155550192',
        resume: 'Priya_Nair_Resume.pdf (284 KB)',
        portfolio_url: 'https://linkedin.com/in/priyanair-dev',
        job_title: 'Senior Laravel Backend Engineer',
        department: 'Engineering',
        recruiter_notes: 'Strong Laravel 12 + MySQL scaling background. Passed technical screen.',
        proposed_salary: '$142,000',
      },
      attachments: {
        resume: {
          name: 'Priya_Nair_Resume.pdf',
          sizeLabel: '284 KB',
          mimeType: 'image/svg+xml',
          dataUrl: createSampleAttachmentDataUrl(
            'Priya Nair — Curriculum Vitae',
            'Senior Laravel Backend Engineer · 6+ yrs PHP 8.3 & MySQL 8'
          ),
        },
      },
      workflowStatus: 'pending_approval',
      currentStepId: 'step_app_approval',
      currentStepName: 'Hiring Manager Offer Approval',
      currentStepType: 'approval',
      assignedRoles: ['hiring-manager', 'hr-manager'],
      dueDate: '2026-12-19',
      createdAt: '2026-12-14 09:20',
      updatedAt: '2026-12-15 11:10',
      completedAt: null,
    },
    {
      id: 102,
      entryCode: 'WF-2026-91204',
      formId: 3,
      parentEntryId: null,
      submitterName: 'Marcus Chen',
      submitterEmail: 'marcus.chen@company.com',
      data: {
        employee_name: 'Marcus Chen',
        email: 'marcus.chen@company.com',
        department: 'Engineering',
        request_type: 'Annual Leave',
        days_requested: '5',
        reason: 'Year-end family travel; sprint handoff completed.',
      },
      workflowStatus: 'pending_approval',
      currentStepId: 'step_lv_mgr',
      currentStepName: 'Department Manager Approval',
      currentStepType: 'approval',
      assignedRoles: ['hiring-manager', 'hr-manager'],
      dueDate: '2026-12-18',
      createdAt: '2026-12-15 14:05',
      updatedAt: '2026-12-15 14:05',
      completedAt: null,
    },
    {
      id: 103,
      entryCode: 'WF-2026-77319',
      formId: 2,
      parentEntryId: null,
      submitterName: 'Sofia Morales',
      submitterEmail: 'sofia.morales@example.com',
      data: {
        full_name: 'Sofia Morales',
        email: 'sofia.morales@example.com',
        role_title: 'Enterprise Account Executive',
        start_date: '2027-01-05',
        workstation: 'MacBook Pro',
        emergency_contact: 'Carlos Morales · +1 212-555-0199',
        id_document: 'Sofia_Morales_ID_Verification.png (410 KB)',
      },
      attachments: {
        id_document: {
          name: 'Sofia_Morales_ID_Verification.png',
          sizeLabel: '410 KB',
          mimeType: 'image/svg+xml',
          dataUrl: createSampleAttachmentDataUrl(
            'Government ID Verification',
            'Sofia Morales · Enterprise Account Executive Onboarding'
          ),
        },
      },
      workflowStatus: 'completed',
      currentStepId: null,
      currentStepName: null,
      currentStepType: null,
      assignedRoles: [],
      dueDate: null,
      createdAt: '2026-12-10 10:00',
      updatedAt: '2026-12-11 16:30',
      completedAt: '2026-12-11 16:30',
    },
  ];

  const activities: WorkflowActivityRecord[] = [
    {
      id: 1,
      entryId: 101,
      entryCode: 'WF-2026-84120',
      formName: 'Job Application Form',
      stepName: 'HR Recruiter Screening Input',
      eventType: 'user_input_saved',
      actorName: 'Elena Vance (Super Admin)',
      status: 'success',
      notes: 'Screening notes and proposed package ($142,000) saved. Routed to Hiring Manager Offer Approval.',
      timestamp: '2026-12-15 11:10',
    },
    {
      id: 2,
      entryId: 102,
      entryCode: 'WF-2026-91204',
      formName: 'Employee Leave & HR Request Form',
      stepName: 'Department Manager Approval',
      eventType: 'step_started',
      actorName: 'Workflow Engine',
      status: 'info',
      notes: 'Extended Leave (>3 Days) confirmation displayed and routed to Department Manager Approval.',
      timestamp: '2026-12-15 14:05',
    },
    {
      id: 3,
      entryId: 103,
      entryCode: 'WF-2026-77319',
      formName: 'Candidate Onboarding & KYC Form',
      stepName: 'Sync New Hire to Payroll Webhook',
      eventType: 'webhook_sent',
      actorName: 'Workflow Engine',
      status: 'success',
      notes: 'Webhook POST https://api.payroll-example.com/v1/new-hires returned HTTP 200 OK. Workflow completed.',
      timestamp: '2026-12-11 16:30',
    },
  ];

  return { entries, activities };
}

export function evaluateConditionRule(cond: ConditionRule | undefined, data: Record<string, string>): boolean {
  if (!cond || !cond.enabled || !cond.field) return true;
  const actual = (data[cond.field] ?? '').trim();
  const expected = (cond.value ?? '').trim();
  switch (cond.operator) {
    case 'is':
      return actual.toLowerCase() === expected.toLowerCase();
    case 'is_not':
      return actual.toLowerCase() !== expected.toLowerCase();
    case 'contains':
      return expected !== '' && actual.toLowerCase().includes(expected.toLowerCase());
    case 'not_contains':
      return expected === '' || !actual.toLowerCase().includes(expected.toLowerCase());
    case 'greater_than':
      return Number(actual) > Number(expected);
    case 'less_than':
      return Number(actual) < Number(expected);
    case 'not_empty':
      return actual !== '';
    case 'empty':
      return actual === '';
    default:
      return true;
  }
}

export function interpolateMergeTags(
  template: string,
  entry: FormEntryRecord,
  formName: string,
  companyName: string
): string {
  const map: Record<string, string> = {
    entry_id: String(entry.id),
    entry_code: entry.entryCode,
    form_name: formName,
    company_name: companyName,
    submitter_name: entry.submitterName,
    submitter_email: entry.submitterEmail,
    status: entry.workflowStatus,
    submitted_at: entry.createdAt,
    tracking_code: entry.data.tracking_code || entry.entryCode,
    ...entry.data,
  };
  return template.replace(/\{([a-zA-Z0-9_.-]+)\}/g, (match, key: string) =>
    key in map ? map[key] : match
  );
}

export function extractNestedJsonValue(payload: Record<string, unknown>, path: string): unknown {
  const trimmed = path.trim();
  if (!trimmed) return undefined;
  if (trimmed in payload) return payload[trimmed];
  const parts = trimmed.split('.');
  let cur: unknown = payload;
  for (const part of parts) {
    if (cur !== null && typeof cur === 'object' && part in (cur as Record<string, unknown>)) {
      cur = (cur as Record<string, unknown>)[part];
    } else {
      return undefined;
    }
  }
  return cur;
}

export function sanitizeWebhookField(value: unknown, fieldType: FormFieldDef['type']): string {
  let clean = '';
  if (Array.isArray(value)) {
    const flat: string[] = [];
    const walk = (arr: unknown[]) => {
      arr.forEach((item) => {
        if (Array.isArray(item)) walk(item);
        else if (item !== null && item !== undefined) {
          const s = String(item).replace(/<[^>]*>/g, '').trim();
          if (s) flat.push(s);
        }
      });
    };
    walk(value);
    clean = flat.join(', ');
  } else if (value !== null && typeof value === 'object') {
    clean = Object.values(value as Record<string, unknown>)
      .map((v) => String(v ?? '').replace(/<[^>]*>/g, '').trim())
      .filter(Boolean)
      .join(', ');
  } else if (typeof value === 'boolean') {
    clean = value ? 'Yes' : 'No';
  } else {
    clean = String(value ?? '').replace(/<[^>]*>/g, '').trim();
  }

  switch (fieldType) {
    case 'number':
      return clean.replace(/[^0-9.-]/g, '');
    case 'phone':
      return clean.replace(/[^0-9+\-\s()]/g, '');
    case 'checkbox':
      return ['1', 'true', 'yes', 'on'].includes(clean.toLowerCase()) ? 'Yes' : clean || 'No';
    case 'date':
      return clean.slice(0, 20);
    case 'file':
      return clean.replace(/[^a-zA-Z0-9._\-/: ]/g, '_').slice(0, 300);
    default:
      return clean.slice(0, 4000);
  }
}

export function mapIncomingWebhookPayload(
  form: HrmsFormRecord,
  payload: Record<string, unknown>,
  mappingText: string,
  enforceValidation: boolean,
  isNewEntry: boolean
): { ok: boolean; data: Record<string, string>; errors: string[] } {
  const fieldsByKey = new Map<string, FormFieldDef>();
  form.fields.forEach((f) => fieldsByKey.set(f.key, f));

  const lines = mappingText
    .split('\n')
    .map((l) => l.trim())
    .filter((l) => l.includes('='));

  const mapped: Record<string, string> = {};

  if (lines.length > 0) {
    lines.forEach((line) => {
      const idx = line.indexOf('=');
      const targetKey = line.slice(0, idx).trim();
      const sourceExpr = line.slice(idx + 1).trim();
      if (!targetKey || !sourceExpr) return;
      let rawVal: unknown;
      if (sourceExpr.includes('{')) {
        rawVal = sourceExpr
          .replace(/\{([a-zA-Z0-9_.-]+)\}/g, (_, p: string) => {
            const found = extractNestedJsonValue(payload, p);
            return found !== undefined && found !== null ? String(found) : '';
          })
          .trim();
      } else {
        rawVal = extractNestedJsonValue(payload, sourceExpr);
      }
      if (rawVal !== undefined && rawVal !== null && rawVal !== '') {
        const def = fieldsByKey.get(targetKey);
        mapped[targetKey] = sanitizeWebhookField(rawVal, def?.type ?? 'text');
      }
    });
  } else {
    form.fields.forEach((field) => {
      const rawVal = extractNestedJsonValue(payload, field.key);
      if (rawVal !== undefined && rawVal !== null) {
        mapped[field.key] = sanitizeWebhookField(rawVal, field.type);
      }
    });
  }

  const errors: string[] = [];
  if (enforceValidation) {
    form.fields.forEach((field) => {
      const val = mapped[field.key];
      if (isNewEntry && field.required && (!val || !val.trim())) {
        errors.push(`${field.label} is required.`);
        return;
      }
      if (val && val.trim()) {
        if (field.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(val)) {
          errors.push(`${field.label} must be a valid email address.`);
        } else if (field.type === 'select' && field.options.trim()) {
          const allowed = field.options.split(',').map((o) => o.trim()).filter(Boolean);
          if (allowed.length > 0 && !allowed.includes(val)) {
            errors.push(`${field.label} must be one of: ${allowed.join(', ')}.`);
          }
        }
      }
    });
  }

  return { ok: errors.length === 0, data: mapped, errors };
}

export function resolveFormQueryPrefill(
  form: HrmsFormRecord,
  previewQueryStr = '',
  baseDefaults: Record<string, string> = {}
): Record<string, string> {
  const allowGlobal = form.submissionSettings?.allowQueryPrefill !== false;
  const searchParams = new URLSearchParams(typeof window !== 'undefined' ? window.location.search : '');
  const cleanPreview = previewQueryStr.trim().replace(/^\?+/, '');
  if (cleanPreview) {
    const previewParams = new URLSearchParams(cleanPreview);
    previewParams.forEach((v, k) => searchParams.set(k, v));
  }

  const out: Record<string, string> = {};
  form.fields.forEach((field) => {
    let val = baseDefaults[field.key] ?? field.defaultValue ?? '';
    if (allowGlobal && field.allowPrefill !== false && field.type !== 'file') {
      const customParam = (field.paramName ?? '').trim();
      const candidateParams = customParam && customParam !== field.key ? [customParam, field.key] : [field.key];
      for (const paramKey of candidateParams) {
        if (searchParams.has(paramKey)) {
          val = sanitizeWebhookField(searchParams.get(paramKey) ?? '', field.type);
          break;
        }
      }
    }
    out[field.key] = val;
  });
  return out;
}

