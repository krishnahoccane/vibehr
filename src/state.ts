import {
  HrmsFormRecord,
  FormAttachmentMeta,
  FormEntryRecord,
  WorkflowActivityRecord,
  createSampleAttachmentDataUrl,
  createSeedForms,
  createSeedFormEntries,
} from './formsWorkflowData.ts';

export type ApplicationStatusKey = string;

export type WorkflowStageType = 'pipeline' | 'hired' | 'exit';

export interface WorkflowStage {
  key: string;
  label: string;
  description: string;
  type: WorkflowStageType;
  isTerminal: boolean;
  isNegative: boolean;
  requiresInterview: boolean;
  requiresOfferApproval: boolean;
}

export interface StatusMeta {
  key: string;
  label: string;
  description: string;
  allowedNext: string[];
  stepIndex: number;
  tone: 'neutral' | 'info' | 'warning' | 'success' | 'danger';
}

export const WORKFLOW_STATUSES: Record<ApplicationStatusKey, StatusMeta> = {
  applied: {
    key: 'applied',
    label: 'Applied',
    description: 'Application received and queued for initial recruiter review.',
    allowedNext: ['screening', 'rejected', 'withdrawn'],
    stepIndex: 0,
    tone: 'neutral',
  },
  screening: {
    key: 'screening',
    label: 'HR Screening',
    description: 'Recruiter is evaluating experience, qualifications, and role fit.',
    allowedNext: ['interview_scheduled', 'rejected', 'withdrawn'],
    stepIndex: 1,
    tone: 'info',
  },
  interview_scheduled: {
    key: 'interview_scheduled',
    label: 'Interview Scheduled',
    description: 'Initial hiring interview has been scheduled with the panel.',
    allowedNext: ['technical_round', 'offer_extended', 'rejected', 'withdrawn'],
    stepIndex: 2,
    tone: 'warning',
  },
  technical_round: {
    key: 'technical_round',
    label: 'Technical Assessment',
    description: 'Candidate is completing technical or functional domain assessment.',
    allowedNext: ['offer_extended', 'rejected', 'withdrawn'],
    stepIndex: 3,
    tone: 'warning',
  },
  offer_extended: {
    key: 'offer_extended',
    label: 'Offer Extended',
    description: 'Formal compensation and employment offer has been issued.',
    allowedNext: ['hired', 'rejected', 'withdrawn'],
    stepIndex: 4,
    tone: 'info',
  },
  hired: {
    key: 'hired',
    label: 'Hired',
    description: 'Offer accepted and candidate onboarded.',
    allowedNext: [],
    stepIndex: 5,
    tone: 'success',
  },
  rejected: {
    key: 'rejected',
    label: 'Rejected',
    description: 'Application did not advance to the next stage.',
    allowedNext: [],
    stepIndex: -1,
    tone: 'danger',
  },
  withdrawn: {
    key: 'withdrawn',
    label: 'Withdrawn',
    description: 'Candidate withdrew from the hiring process.',
    allowedNext: [],
    stepIndex: -1,
    tone: 'neutral',
  },
};

export const PIPELINE_STAGES: string[] = [
  'applied',
  'screening',
  'interview_scheduled',
  'technical_round',
  'offer_extended',
  'hired',
];

export const SYSTEM_DEFAULT_WORKFLOW: WorkflowStage[] = [
  {
    key: 'applied',
    label: 'Applied',
    description: 'Application received and queued for initial recruiter review.',
    type: 'pipeline',
    isTerminal: false,
    isNegative: false,
    requiresInterview: false,
    requiresOfferApproval: false,
  },
  {
    key: 'screening',
    label: 'HR Screening',
    description: 'Recruiter is evaluating qualifications and role fit.',
    type: 'pipeline',
    isTerminal: false,
    isNegative: false,
    requiresInterview: false,
    requiresOfferApproval: false,
  },
  {
    key: 'interview_scheduled',
    label: 'Interview Scheduled',
    description: 'Initial hiring interview has been scheduled with the panel.',
    type: 'pipeline',
    isTerminal: false,
    isNegative: false,
    requiresInterview: true,
    requiresOfferApproval: false,
  },
  {
    key: 'technical_round',
    label: 'Technical Assessment',
    description: 'Candidate is completing technical or functional domain assessment.',
    type: 'pipeline',
    isTerminal: false,
    isNegative: false,
    requiresInterview: false,
    requiresOfferApproval: false,
  },
  {
    key: 'offer_extended',
    label: 'Offer Extended',
    description: 'Formal compensation and employment offer has been issued.',
    type: 'pipeline',
    isTerminal: false,
    isNegative: false,
    requiresInterview: false,
    requiresOfferApproval: true,
  },
  {
    key: 'hired',
    label: 'Hired',
    description: 'Offer accepted and candidate onboarded.',
    type: 'hired',
    isTerminal: true,
    isNegative: false,
    requiresInterview: false,
    requiresOfferApproval: true,
  },
  {
    key: 'rejected',
    label: 'Rejected',
    description: 'Application did not advance to the next stage.',
    type: 'exit',
    isTerminal: true,
    isNegative: true,
    requiresInterview: false,
    requiresOfferApproval: false,
  },
  {
    key: 'withdrawn',
    label: 'Withdrawn',
    description: 'Candidate withdrew from the hiring process.',
    type: 'exit',
    isTerminal: true,
    isNegative: true,
    requiresInterview: false,
    requiresOfferApproval: false,
  },
];

export function cloneWorkflowStages(stages: WorkflowStage[]): WorkflowStage[] {
  return stages.map((s) => ({ ...s }));
}

export function slugifyStageKey(label: string, fallbackIndex: number): string {
  const slug = label
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '_')
    .replace(/^_+|_+$/g, '')
    .slice(0, 48);
  return slug || `stage_${fallbackIndex + 1}`;
}

export function normalizeWorkflowStages(raw: WorkflowStage[]): WorkflowStage[] {
  const result: WorkflowStage[] = [];
  const usedKeys = new Set<string>();

  for (let i = 0; i < raw.length; i++) {
    const st = raw[i];
    const label = String(st.label ?? '').trim();
    if (!label) continue;

    const baseKey = slugifyStageKey(st.key?.trim() ? st.key : label, result.length);
    let key = baseKey;
    let suffix = 2;
    while (usedKeys.has(key)) {
      key = `${baseKey}_${suffix}`;
      suffix++;
    }
    usedKeys.add(key);

    const type: WorkflowStageType =
      st.type === 'hired' || st.type === 'exit' || st.type === 'pipeline'
        ? st.type
        : st.isNegative
          ? 'exit'
          : st.isTerminal
            ? 'hired'
            : 'pipeline';

    result.push({
      key,
      label: label.slice(0, 80),
      description: String(st.description ?? '').trim().slice(0, 260),
      type,
      isTerminal: type === 'hired' || type === 'exit',
      isNegative: type === 'exit',
      requiresInterview: Boolean(st.requiresInterview),
      requiresOfferApproval: Boolean(st.requiresOfferApproval),
    });
  }

  const pipelineIndices: number[] = [];
  let hasHired = false;
  result.forEach((st, idx) => {
    if (!st.isNegative) {
      pipelineIndices.push(idx);
      if (st.isTerminal) hasHired = true;
    }
  });
  if (!hasHired && pipelineIndices.length >= 2) {
    const lastIdx = pipelineIndices[pipelineIndices.length - 1];
    result[lastIdx].type = 'hired';
    result[lastIdx].isTerminal = true;
  }

  return result;
}

export interface PermissionItem {
  slug: string;
  module: string;
  name: string;
  description: string;
}

export const ALL_PERMISSIONS: PermissionItem[] = [
  { slug: 'dashboard.view', module: 'Dashboard', name: 'View Dashboard', description: 'Access HR metrics and recruitment overview' },
  { slug: 'roles.view', module: 'Roles & Permissions', name: 'View Roles', description: 'View roles and permission assignments' },
  { slug: 'roles.create', module: 'Roles & Permissions', name: 'Create Roles', description: 'Create custom organizational roles' },
  { slug: 'roles.edit', module: 'Roles & Permissions', name: 'Edit Roles', description: 'Modify role permissions' },
  { slug: 'roles.delete', module: 'Roles & Permissions', name: 'Delete Roles', description: 'Remove non-system roles' },
  { slug: 'jobs.view', module: 'Jobs', name: 'View Jobs', description: 'List and view job postings and applicant counts' },
  { slug: 'jobs.create', module: 'Jobs', name: 'Create Jobs', description: 'Publish new job openings' },
  { slug: 'jobs.edit', module: 'Jobs', name: 'Edit Jobs', description: 'Modify job descriptions and details' },
  { slug: 'jobs.toggle_status', module: 'Jobs', name: 'Toggle Job Status', description: 'Activate or deactivate job postings' },
  { slug: 'jobs.delete', module: 'Jobs', name: 'Delete Jobs', description: 'Delete job openings' },
  { slug: 'applications.view', module: 'Applications', name: 'View Applications', description: 'Inspect candidate submissions and resumes' },
  { slug: 'applications.update_status', module: 'Applications', name: 'Update Status', description: 'Advance or reject candidates in workflow' },
  { slug: 'applications.schedule_interview', module: 'Applications', name: 'Schedule Interviews', description: 'Assign interview slots and rooms' },
  { slug: 'applications.approve_offer', module: 'Applications', name: 'Approve Offers & Hire', description: 'Extend offers and mark candidates hired' },
  { slug: 'settings.view', module: 'Settings', name: 'View Settings', description: 'View Firebase OTP, SMTP, and Redis settings' },
  { slug: 'settings.manage', module: 'Settings', name: 'Manage Settings', description: 'Update Firebase OTP, SMTP, and Redis config' },
  { slug: 'forms.view', module: 'Forms & Automation', name: 'View Forms & Rules', description: 'Inspect HRMS forms, confirmations, notifications, and workflow builders' },
  { slug: 'forms.manage', module: 'Forms & Automation', name: 'Manage Forms & Rules', description: 'Create and configure forms, post-submission rules, and multi-step workflows' },
  { slug: 'workflows.inbox', module: 'Workflow Dashboard', name: 'Workflow Inbox & Actions', description: 'Process assigned approval, user input, and linked form workflow tasks' },
  { slug: 'workflows.status', module: 'Workflow Dashboard', name: 'Workflow Status & Activity', description: 'Monitor entry progress, display columns, and complete activity audit trails' },
  { slug: 'workflows.reports', module: 'Workflow Dashboard', name: 'Workflow Performance Reports', description: 'Analyze completion rates, approval turnaround, and step bottlenecks' },
];

export interface RoleRecord {
  id: number;
  name: string;
  slug: string;
  description: string;
  isSystem: boolean;
  usersCount: number;
  permissions: string[];
}

export interface JobRecord {
  id: number;
  code: string;
  title: string;
  department: string;
  location: string;
  employmentType: 'full_time' | 'part_time' | 'contract' | 'internship';
  workMode: 'onsite' | 'hybrid' | 'remote';
  salaryRange: string;
  openings: number;
  summary: string;
  description: string;
  requirements: string;
  status: 'active' | 'inactive';
  useDefaultWorkflow: boolean;
  customWorkflow: WorkflowStage[] | null;
  applicationFormId?: number | null;
  createdAt: string;
}

export interface StatusHistoryEntry {
  fromStatus: ApplicationStatusKey | null;
  toStatus: ApplicationStatusKey;
  notes: string;
  visibleToCandidate: boolean;
  actor: string;
  timestamp: string;
}

export interface ApplicationRecord {
  id: number;
  trackingCode: string;
  jobId: number;
  fullName: string;
  email: string;
  mobileNumber: string;
  mobileVerified: boolean;
  experienceYears: number;
  currentCompany: string;
  expectedSalary: string;
  portfolioUrl: string;
  coverLetter: string;
  resumeName?: string;
  attachments?: Record<string, FormAttachmentMeta>;
  status: ApplicationStatusKey;
  interviewAt?: string;
  interviewLocation?: string;
  createdAt: string;
  history: StatusHistoryEntry[];
}

export type ThemeKey =
  | 'slate-cobalt'
  | 'obsidian-indigo'
  | 'emerald-civic'
  | 'graphite-amber'
  | 'nordic-teal';

export type LoginStyleKey =
  | 'centered-card'
  | 'split-brand'
  | 'editorial-sidebar'
  | 'elevated-banner';

export type MenuStyleKey =
  | 'sidebar-light'
  | 'sidebar-dark'
  | 'sidebar-compact'
  | 'top-horizontal';

export interface ThemePreset {
  key: ThemeKey;
  name: string;
  description: string;
  accentHex: string;
  accentBg: string;
  accentText: string;
  accentSoft: string;
  canvasBg: string;
  panelDark: string;
}

export const UI_THEMES: Record<ThemeKey, ThemePreset> = {
  'slate-cobalt': {
    key: 'slate-cobalt',
    name: 'Slate & Cobalt',
    description: 'Crisp neutral workspace with enterprise cobalt primary actions.',
    accentHex: '#1d4ed8',
    accentBg: 'bg-blue-700 hover:bg-blue-800',
    accentText: 'text-blue-700',
    accentSoft: 'bg-blue-50 text-blue-900 border-blue-700',
    canvasBg: 'bg-slate-50',
    panelDark: 'bg-slate-900',
  },
  'obsidian-indigo': {
    key: 'obsidian-indigo',
    name: 'Obsidian Indigo',
    description: 'Deep executive indigo contrast with clean high-legibility panels.',
    accentHex: '#4338ca',
    accentBg: 'bg-indigo-700 hover:bg-indigo-800',
    accentText: 'text-indigo-700',
    accentSoft: 'bg-indigo-50 text-indigo-900 border-indigo-700',
    canvasBg: 'bg-slate-50',
    panelDark: 'bg-indigo-950',
  },
  'emerald-civic': {
    key: 'emerald-civic',
    name: 'Forest Emerald',
    description: 'Calm institutional green paired with balanced neutral surfaces.',
    accentHex: '#047857',
    accentBg: 'bg-emerald-700 hover:bg-emerald-800',
    accentText: 'text-emerald-700',
    accentSoft: 'bg-emerald-50 text-emerald-900 border-emerald-700',
    canvasBg: 'bg-stone-50',
    panelDark: 'bg-emerald-950',
  },
  'graphite-amber': {
    key: 'graphite-amber',
    name: 'Graphite & Amber',
    description: 'Warm architectural charcoal accents with understated amber highlights.',
    accentHex: '#b45309',
    accentBg: 'bg-amber-700 hover:bg-amber-800',
    accentText: 'text-amber-700',
    accentSoft: 'bg-amber-50 text-amber-900 border-amber-700',
    canvasBg: 'bg-zinc-50',
    panelDark: 'bg-zinc-900',
  },
  'nordic-teal': {
    key: 'nordic-teal',
    name: 'Nordic Teal',
    description: 'Refined coastal teal primary controls over crisp neutral surfaces.',
    accentHex: '#0f766e',
    accentBg: 'bg-teal-700 hover:bg-teal-800',
    accentText: 'text-teal-700',
    accentSoft: 'bg-teal-50 text-teal-900 border-teal-700',
    canvasBg: 'bg-slate-50',
    panelDark: 'bg-teal-950',
  },
};

export const LOGIN_STYLES: Record<LoginStyleKey, { key: LoginStyleKey; name: string; description: string }> = {
  'centered-card': {
    key: 'centered-card',
    name: 'Centered Minimal Card',
    description: 'Focused single-column login panel centered on a clean neutral canvas.',
  },
  'split-brand': {
    key: 'split-brand',
    name: 'Split Brand Showcase',
    description: '50/50 split with themed company panel on the left and sign-in form on the right.',
  },
  'editorial-sidebar': {
    key: 'editorial-sidebar',
    name: 'Left Form & Visual Stage',
    description: 'Full-height anchored white form column paired with a themed backdrop.',
  },
  'elevated-banner': {
    key: 'elevated-banner',
    name: 'Top Header Banner',
    description: 'Full-width themed brand banner framing an elevated login card below.',
  },
};

export const MENU_STYLES: Record<MenuStyleKey, { key: MenuStyleKey; name: string; description: string }> = {
  'sidebar-light': {
    key: 'sidebar-light',
    name: 'Light Expanded Sidebar',
    description: 'Classic 256px white left sidebar with subtle hairline borders.',
  },
  'sidebar-dark': {
    key: 'sidebar-dark',
    name: 'Dark Contrast Sidebar',
    description: 'Deep themed left sidebar paired with a bright workspace canvas.',
  },
  'sidebar-compact': {
    key: 'sidebar-compact',
    name: 'Compact Rail Navigation',
    description: 'Slim left navigation rail maximizing width for dense HR tables.',
  },
  'top-horizontal': {
    key: 'top-horizontal',
    name: 'Horizontal Top Bar',
    description: 'Single-row top navigation bar with full-width spacious content layout.',
  },
};

export interface SystemSettings {
  companyName: string;
  companyTagline: string;
  companyEmail: string;
  companyPhone: string;
  companyWebsite: string;
  companyAddress: string;
  uiTheme: ThemeKey;
  loginStyle: LoginStyleKey;
  menuStyle: MenuStyleKey;
  installed: boolean;
  installStep: number;
  db: {
    host: string;
    port: number;
    database: string;
    username: string;
    connected: boolean;
  };
  redis: {
    enabled: boolean;
    skipped: boolean;
    host: string;
    port: number;
  };
  smtp: {
    host: string;
    port: number;
    username: string;
    encryption: 'tls' | 'ssl' | 'none';
    fromAddress: string;
    fromName: string;
    verified: boolean;
  };
  firebase: {
    otpEnabled: boolean;
    apiKey: string;
    authDomain: string;
    projectId: string;
    storageBucket: string;
    messagingSenderId: string;
    appId: string;
  };
  superAdmin: {
    name: string;
    email: string;
  };
  defaultWorkflow: WorkflowStage[];
}

export interface AppData {
  settings: SystemSettings;
  roles: RoleRecord[];
  jobs: JobRecord[];
  applications: ApplicationRecord[];
  forms: HrmsFormRecord[];
  formEntries: FormEntryRecord[];
  workflowActivities: WorkflowActivityRecord[];
  activeRoleSlug: string;
}

const STORAGE_KEY = 'company_hrms_laravel_state_v3';

export function createInitialData(): AppData {
  const seedWorkflow = createSeedFormEntries();
  return {
    activeRoleSlug: 'super-admin',
    settings: {
      companyName: 'Your Company',
      companyTagline: 'Modern People Operations & Talent Acquisition',
      companyEmail: 'hr@company.com',
      companyPhone: '+1 (512) 555-0190',
      companyWebsite: 'https://company.com',
      companyAddress: '400 Congress Ave, Austin, TX',
      uiTheme: 'slate-cobalt',
      loginStyle: 'split-brand',
      menuStyle: 'sidebar-light',
      installed: true,
      installStep: 1,
      db: {
        host: '127.0.0.1',
        port: 3306,
        database: 'company_hrms',
        username: 'hrms_admin',
        connected: true,
      },
      redis: {
        enabled: false,
        skipped: true,
        host: '127.0.0.1',
        port: 6379,
      },
      smtp: {
        host: 'smtp.mailgun.org',
        port: 587,
        username: 'postmaster@company.com',
        encryption: 'tls',
        fromAddress: 'hr@company.com',
        fromName: 'Company HR',
        verified: true,
      },
      firebase: {
        otpEnabled: true,
        apiKey: 'AIzaSyDemoConfigureYourOwnFirebaseKey',
        authDomain: 'company-hrms.firebaseapp.com',
        projectId: 'company-hrms',
        storageBucket: 'company-hrms.appspot.com',
        messagingSenderId: '892410394812',
        appId: '1:892410394812:web:48c9d01a2f',
      },
      superAdmin: {
        name: 'Elena Vance',
        email: 'admin@company.com',
      },
      defaultWorkflow: cloneWorkflowStages(SYSTEM_DEFAULT_WORKFLOW),
    },
    roles: [
      {
        id: 1,
        name: 'Super Admin',
        slug: 'super-admin',
        description: 'Unrestricted access to all HRMS modules, RBAC, and system settings.',
        isSystem: true,
        usersCount: 1,
        permissions: ALL_PERMISSIONS.map((p) => p.slug),
      },
      {
        id: 2,
        name: 'HR Manager',
        slug: 'hr-manager',
        description: 'Manages job postings, hiring workflow approvals, offers, and HR analytics.',
        isSystem: true,
        usersCount: 3,
        permissions: [
          'dashboard.view', 'roles.view',
          'jobs.view', 'jobs.create', 'jobs.edit', 'jobs.toggle_status',
          'applications.view', 'applications.update_status', 'applications.schedule_interview', 'applications.approve_offer',
          'settings.view',
          'forms.view', 'forms.manage', 'workflows.inbox', 'workflows.status', 'workflows.reports',
        ],
      },
      {
        id: 3,
        name: 'Talent Recruiter',
        slug: 'recruiter',
        description: 'Publishes jobs, screens candidates, and coordinates interview schedules.',
        isSystem: false,
        usersCount: 5,
        permissions: [
          'dashboard.view',
          'jobs.view', 'jobs.create', 'jobs.edit', 'jobs.toggle_status',
          'applications.view', 'applications.update_status', 'applications.schedule_interview',
          'forms.view', 'workflows.inbox', 'workflows.status',
        ],
      },
      {
        id: 4,
        name: 'Hiring Manager',
        slug: 'hiring-manager',
        description: 'Reviews shortlisted applicants, leads technical rounds, and approves offers.',
        isSystem: false,
        usersCount: 4,
        permissions: [
          'dashboard.view',
          'jobs.view',
          'applications.view', 'applications.update_status', 'applications.approve_offer',
          'workflows.inbox', 'workflows.status', 'workflows.reports',
        ],
      },
      {
        id: 5,
        name: 'Interviewer',
        slug: 'interviewer',
        description: 'Read-only access to assigned candidate dossiers and interview feedback.',
        isSystem: false,
        usersCount: 8,
        permissions: ['dashboard.view', 'jobs.view', 'applications.view', 'workflows.inbox', 'workflows.status'],
      },
    ],
    jobs: [
      {
        id: 1,
        code: 'JOB-2026-001',
        title: 'Senior Laravel Backend Engineer',
        department: 'Engineering',
        location: 'Austin, TX',
        employmentType: 'full_time',
        workMode: 'hybrid',
        salaryRange: '$135,000 - $160,000',
        openings: 2,
        summary: 'Architect high-throughput PHP 8.3 & MySQL services powering our core enterprise HR and payroll engines.',
        description: 'Lead database schema design, Eloquent query optimization, queue architecture, and clean Blade web modules for our internal operations suite.',
        requirements: '5+ years PHP & Laravel experience\nDeep MySQL indexing and transaction tuning\nRedis caching and queue worker design\nStrong automated testing discipline with PHPUnit',
        status: 'active',
        useDefaultWorkflow: true,
        customWorkflow: null,
        createdAt: '2026-11-28',
      },
      {
        id: 2,
        code: 'JOB-2026-002',
        title: 'People Operations Partner',
        department: 'Human Resources',
        location: 'Chicago, IL',
        employmentType: 'full_time',
        workMode: 'hybrid',
        salaryRange: '$88,000 - $105,000',
        openings: 1,
        summary: 'Guide hiring managers through structured interviews, compliance audits, and onboarding workflows.',
        description: 'Own full-cycle recruitment coordination, HRIS data hygiene, employee relations, and compensation benchmarking across technical and commercial departments.',
        requirements: '3+ years HRBP or People Operations experience\nHands-on experience with recruitment workflow compliance\nClear written communication and stakeholder alignment',
        status: 'active',
        useDefaultWorkflow: true,
        customWorkflow: null,
        createdAt: '2026-12-01',
      },
      {
        id: 3,
        code: 'JOB-2026-003',
        title: 'Database Reliability Engineer (MySQL)',
        department: 'Infrastructure',
        location: 'Remote (US)',
        employmentType: 'full_time',
        workMode: 'remote',
        salaryRange: '$145,000 - $170,000',
        openings: 1,
        summary: 'Ensure zero-downtime MySQL 8 replication, automated failover, and query performance governance.',
        description: 'Manage production MySQL clusters, backup verification drills, slow-query remediation, and capacity planning across multi-region deployments.',
        requirements: '4+ years production MySQL 8 administration\nInnoDB internals, replication topologies, and Point-in-Time recovery\nLinux performance profiling and Terraform automation',
        status: 'active',
        useDefaultWorkflow: true,
        customWorkflow: null,
        createdAt: '2026-12-04',
      },
      {
        id: 4,
        code: 'JOB-2026-004',
        title: 'Enterprise Account Executive',
        department: 'Commercial',
        location: 'New York, NY',
        employmentType: 'full_time',
        workMode: 'onsite',
        salaryRange: '$110,000 - $140,000 + OTE',
        openings: 2,
        summary: 'Drive mid-market and enterprise software deployments across North American finance and manufacturing teams.',
        description: 'Manage end-to-end discovery, security review coordination, and multi-year contract negotiation with VP and C-level buyers.',
        requirements: '4+ years B2B SaaS closing experience\nConsistent quota attainment above 110%\nConsultative pipeline management',
        status: 'inactive',
        useDefaultWorkflow: true,
        customWorkflow: null,
        createdAt: '2026-11-12',
      },
    ],
    applications: [
      {
        id: 1,
        trackingCode: 'APP-2026-48219',
        jobId: 1,
        fullName: 'Marcus Chen',
        email: 'marcus.chen@example.com',
        mobileNumber: '+14155550192',
        mobileVerified: true,
        experienceYears: 7,
        currentCompany: 'Northstar Logistics',
        expectedSalary: '$148,000',
        portfolioUrl: 'https://github.com/mchen-php',
        coverLetter: 'Led migration of a legacy ERP to Laravel 11 and MySQL 8, reducing p95 reporting latency by 62%.',
        resumeName: 'Marcus_Chen_Resume.pdf',
        attachments: {
          resume: {
            name: 'Marcus_Chen_Resume.pdf',
            sizeLabel: '312 KB',
            mimeType: 'image/svg+xml',
            dataUrl: createSampleAttachmentDataUrl(
              'Marcus Chen — Resume / CV',
              'Senior Laravel Backend Engineer · APP-2026-48219'
            ),
          },
        },
        status: 'technical_round',
        interviewAt: '2026-12-16T14:00',
        interviewLocation: 'Engineering Panel · Meet Room B',
        createdAt: '2026-12-06',
        history: [
          {
            fromStatus: 'interview_scheduled',
            toStatus: 'technical_round',
            notes: 'Strong architectural clarity during initial panel. Advanced to MySQL schema & Laravel system design exercise.',
            visibleToCandidate: true,
            actor: 'Elena Vance',
            timestamp: 'Dec 12, 2026 11:20',
          },
          {
            fromStatus: 'screening',
            toStatus: 'interview_scheduled',
            notes: 'Initial engineering manager interview confirmed for Dec 16.',
            visibleToCandidate: true,
            actor: 'Elena Vance',
            timestamp: 'Dec 09, 2026 15:05',
          },
          {
            fromStatus: 'applied',
            toStatus: 'screening',
            notes: 'Moved to HR screening after reviewing PHP 8 & MySQL production scale background.',
            visibleToCandidate: true,
            actor: 'Elena Vance',
            timestamp: 'Dec 07, 2026 09:40',
          },
          {
            fromStatus: null,
            toStatus: 'applied',
            notes: 'Application submitted and mobile number verified via Firebase OTP.',
            visibleToCandidate: true,
            actor: 'Candidate Portal',
            timestamp: 'Dec 06, 2026 18:12',
          },
        ],
      },
      {
        id: 2,
        trackingCode: 'APP-2026-51044',
        jobId: 1,
        fullName: 'Priya Nair',
        email: 'priya.nair@example.com',
        mobileNumber: '+13125550148',
        mobileVerified: true,
        experienceYears: 6,
        currentCompany: 'ClearLedger Systems',
        expectedSalary: '$152,000',
        portfolioUrl: 'https://priyanair.dev',
        coverLetter: 'Built high-compliance Laravel payroll pipelines serving 90,000+ monthly active employees.',
        status: 'offer_extended',
        createdAt: '2026-12-02',
        history: [
          {
            fromStatus: 'technical_round',
            toStatus: 'offer_extended',
            notes: 'Unanimous hire recommendation from engineering panel. Written offer package sent via email.',
            visibleToCandidate: true,
            actor: 'Elena Vance',
            timestamp: 'Dec 13, 2026 16:30',
          },
          {
            fromStatus: null,
            toStatus: 'applied',
            notes: 'Application submitted and mobile number verified via Firebase OTP.',
            visibleToCandidate: true,
            actor: 'Candidate Portal',
            timestamp: 'Dec 02, 2026 10:15',
          },
        ],
      },
      {
        id: 3,
        trackingCode: 'APP-2026-60912',
        jobId: 2,
        fullName: 'Hannah Lindqvist',
        email: 'hannah.l@example.com',
        mobileNumber: '+13125550187',
        mobileVerified: true,
        experienceYears: 5,
        currentCompany: 'Veridian Health',
        expectedSalary: '$98,000',
        portfolioUrl: 'https://linkedin.com/in/hlindqvist',
        coverLetter: 'Scaled structured hiring scorecards across a 220-person organization.',
        status: 'interview_scheduled',
        interviewAt: '2026-12-17T10:30',
        interviewLocation: 'Chicago HQ — Room 4A / Video Bridge',
        createdAt: '2026-12-08',
        history: [
          {
            fromStatus: 'screening',
            toStatus: 'interview_scheduled',
            notes: 'Scheduled hiring panel interview with VP of People Operations.',
            visibleToCandidate: true,
            actor: 'Elena Vance',
            timestamp: 'Dec 11, 2026 14:15',
          },
          {
            fromStatus: null,
            toStatus: 'applied',
            notes: 'Application submitted and mobile number verified via Firebase OTP.',
            visibleToCandidate: true,
            actor: 'Candidate Portal',
            timestamp: 'Dec 08, 2026 13:02',
          },
        ],
      },
      {
        id: 4,
        trackingCode: 'APP-2026-73205',
        jobId: 3,
        fullName: 'David Okafor',
        email: 'd.okafor@example.com',
        mobileNumber: '+16465550123',
        mobileVerified: true,
        experienceYears: 8,
        currentCompany: 'Strata Financial',
        expectedSalary: '$162,000',
        portfolioUrl: 'https://github.com/dokafor-db',
        coverLetter: 'Designed automated MySQL 8 InnoDB Cluster failover across three availability zones.',
        status: 'applied',
        createdAt: '2026-12-13',
        history: [
          {
            fromStatus: null,
            toStatus: 'applied',
            notes: 'Application submitted and mobile number verified via Firebase OTP.',
            visibleToCandidate: true,
            actor: 'Candidate Portal',
            timestamp: 'Dec 13, 2026 09:48',
          },
        ],
      },
      {
        id: 5,
        trackingCode: 'APP-2026-39811',
        jobId: 4,
        fullName: 'Sofia Morales',
        email: 'sofia.morales@example.com',
        mobileNumber: '+12125550166',
        mobileVerified: true,
        experienceYears: 6,
        currentCompany: 'Apex Cloud Corp',
        expectedSalary: '$130,000',
        portfolioUrl: '',
        coverLetter: 'Consistently delivered $1.8M+ ARR in enterprise accounts.',
        status: 'hired',
        createdAt: '2026-11-18',
        history: [
          {
            fromStatus: 'offer_extended',
            toStatus: 'hired',
            notes: 'Signed employment agreement received. Onboarding scheduled for January 5.',
            visibleToCandidate: true,
            actor: 'Elena Vance',
            timestamp: 'Dec 05, 2026 17:00',
          },
          {
            fromStatus: null,
            toStatus: 'applied',
            notes: 'Application submitted and mobile number verified via Firebase OTP.',
            visibleToCandidate: true,
            actor: 'Candidate Portal',
            timestamp: 'Nov 18, 2026 11:30',
          },
        ],
      },
    ],
    forms: createSeedForms('Your Company'),
    formEntries: seedWorkflow.entries,
    workflowActivities: seedWorkflow.activities,
  };
}

export function loadAppData(): AppData {
  try {
    const raw = localStorage.getItem(STORAGE_KEY);
    if (!raw) return createInitialData();
    const parsed = JSON.parse(raw) as AppData;
    if (!parsed.roles || !parsed.jobs || !parsed.applications || !parsed.settings) {
      return createInitialData();
    }
    if (!Array.isArray(parsed.settings.defaultWorkflow) || parsed.settings.defaultWorkflow.length < 2) {
      parsed.settings.defaultWorkflow = cloneWorkflowStages(SYSTEM_DEFAULT_WORKFLOW);
    }
    parsed.jobs = parsed.jobs.map((job) => ({
      ...job,
      useDefaultWorkflow: job.useDefaultWorkflow ?? true,
      customWorkflow: Array.isArray(job.customWorkflow) ? job.customWorkflow : null,
      applicationFormId: typeof job.applicationFormId === 'number' ? job.applicationFormId : null,
    }));
    if (!Array.isArray(parsed.forms) || parsed.forms.length === 0) {
      parsed.forms = createSeedForms(parsed.settings.companyName || 'Your Company');
    } else {
      const legacyHiddenDefaults = new Set(['job_title', 'department', 'recruiter_notes', 'proposed_salary']);
      parsed.forms = parsed.forms.map((f) => {
        const subSettings = {
          ...(f.submissionSettings || {}),
          allowQueryPrefill: f.submissionSettings?.allowQueryPrefill ?? true,
        };
        let fields = Array.isArray(f.fields)
          ? f.fields.map((fld) => ({
              ...fld,
              width:
                fld.width === 'full' || fld.width === '1/2' || fld.width === '1/3' || fld.width === '1/4'
                  ? fld.width
                  : fld.type === 'textarea' ||
                      fld.type === 'file' ||
                      ((f.slug === 'job-application' || f.category === 'recruitment') &&
                        (fld.key === 'mobile_number' || fld.key === 'phone' || fld.type === 'phone'))
                    ? ('full' as const)
                    : ('1/2' as const),
              hidden: typeof fld.hidden === 'boolean' ? fld.hidden : f.slug === 'job-application' && legacyHiddenDefaults.has(fld.key),
              allowPrefill: typeof fld.allowPrefill === 'boolean' ? fld.allowPrefill : fld.type !== 'file',
              paramName: typeof fld.paramName === 'string' ? fld.paramName : '',
            }))
          : [];
        if (f.slug === 'job-application' && !fields.some((fld) => fld.key === 'resume') && !fields.some((fld) => fld.key === 'portfolio_url')) {
          const insertAt = Math.min(3, fields.length);
          fields = [
            ...fields.slice(0, insertAt),
            { key: 'resume', label: 'Resume / CV', type: 'file', required: true, options: 'pdf,doc,docx', defaultValue: '', width: 'full', hidden: false, allowPrefill: false, paramName: '' },
            { key: 'portfolio_url', label: 'Portfolio / LinkedIn URL', type: 'url', required: true, options: '', defaultValue: '', width: '1/2', hidden: false, allowPrefill: true, paramName: 'portfolio' },
            { key: 'cover_letter', label: 'Cover Note', type: 'textarea', required: false, options: '', defaultValue: '', width: 'full', hidden: false, allowPrefill: true, paramName: 'note' },
            ...fields.slice(insertAt),
          ];
        }
        return {
          ...f,
          fields,
          submissionSettings: subSettings,
          incomingWebhooks: Array.isArray(f.incomingWebhooks) ? f.incomingWebhooks : [],
        };
      });
    }
    if (!Array.isArray(parsed.formEntries) || !Array.isArray(parsed.workflowActivities)) {
      const seedWf = createSeedFormEntries();
      parsed.formEntries = Array.isArray(parsed.formEntries) ? parsed.formEntries : seedWf.entries;
      parsed.workflowActivities = Array.isArray(parsed.workflowActivities) ? parsed.workflowActivities : seedWf.activities;
    } else {
      parsed.formEntries = parsed.formEntries.map((entry) => {
        if (entry.id === 101 && !entry.data?.resume) {
          return {
            ...entry,
            data: { ...entry.data, resume: 'Priya_Nair_Resume.pdf (284 KB)' },
            attachments: {
              ...(entry.attachments ?? {}),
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
          };
        }
        return entry;
      });
    }
    parsed.applications = parsed.applications.map((app) => {
      if (app.id === 1 && !app.resumeName) {
        return {
          ...app,
          resumeName: 'Marcus_Chen_Resume.pdf',
          attachments: {
            ...(app.attachments ?? {}),
            resume: {
              name: 'Marcus_Chen_Resume.pdf',
              sizeLabel: '312 KB',
              mimeType: 'image/svg+xml',
              dataUrl: createSampleAttachmentDataUrl(
                'Marcus Chen — Resume / CV',
                'Senior Laravel Backend Engineer · APP-2026-48219'
              ),
            },
          },
        };
      }
      return app;
    });
    // Ensure upgraded roles receive workflow permissions seamlessly
    parsed.roles = parsed.roles.map((r) => {
      if (r.slug === 'super-admin') {
        return { ...r, permissions: ALL_PERMISSIONS.map((p) => p.slug) };
      }
      if (r.slug === 'hr-manager' && !r.permissions.includes('forms.manage')) {
        return {
          ...r,
          permissions: Array.from(new Set([...r.permissions, 'forms.view', 'forms.manage', 'workflows.inbox', 'workflows.status', 'workflows.reports'])),
        };
      }
      if ((r.slug === 'recruiter' || r.slug === 'hiring-manager') && !r.permissions.includes('workflows.inbox')) {
        return {
          ...r,
          permissions: Array.from(new Set([...r.permissions, 'workflows.inbox', 'workflows.status'])),
        };
      }
      return r;
    });
    return parsed;
  } catch {
    return createInitialData();
  }
}

export function saveAppData(data: AppData): void {
  try {
    localStorage.setItem(STORAGE_KEY, JSON.stringify(data));
  } catch {
    // Ignore storage quota errors in sandboxed iframes
  }
}

export function getActiveRole(data: AppData): RoleRecord {
  return data.roles.find((r) => r.slug === data.activeRoleSlug) ?? data.roles[0];
}

export function hasPermission(data: AppData, slug: string): boolean {
  const role = getActiveRole(data);
  if (role.slug === 'super-admin') return true;
  return role.permissions.includes(slug);
}

export function resolveJobWorkflow(data: AppData, job?: JobRecord): WorkflowStage[] {
  if (job && !job.useDefaultWorkflow && Array.isArray(job.customWorkflow) && job.customWorkflow.length >= 2) {
    return job.customWorkflow;
  }
  return data.settings.defaultWorkflow.length >= 2
    ? data.settings.defaultWorkflow
    : SYSTEM_DEFAULT_WORKFLOW;
}

export function getPipelineStages(stages: WorkflowStage[]): WorkflowStage[] {
  return stages.filter((s) => !s.isNegative);
}

export function getExitStages(stages: WorkflowStage[]): WorkflowStage[] {
  return stages.filter((s) => s.isNegative);
}

export function getInitialStage(stages: WorkflowStage[]): WorkflowStage {
  const pipeline = getPipelineStages(stages);
  return pipeline[0] ?? stages[0] ?? SYSTEM_DEFAULT_WORKFLOW[0];
}

export function findWorkflowStage(
  stages: WorkflowStage[],
  statusKey: string,
  defaultWorkflow: WorkflowStage[] = SYSTEM_DEFAULT_WORKFLOW
): WorkflowStage {
  const inJob = stages.find((s) => s.key === statusKey);
  if (inJob) return inJob;

  const inDefault = defaultWorkflow.find((s) => s.key === statusKey);
  if (inDefault) return inDefault;

  const fallback = WORKFLOW_STATUSES[statusKey];
  if (fallback) {
    const isNeg = statusKey === 'rejected' || statusKey === 'withdrawn';
    const isHired = statusKey === 'hired';
    return {
      key: fallback.key,
      label: fallback.label,
      description: fallback.description,
      type: isNeg ? 'exit' : isHired ? 'hired' : 'pipeline',
      isTerminal: isNeg || isHired,
      isNegative: isNeg,
      requiresInterview: statusKey === 'interview_scheduled',
      requiresOfferApproval: statusKey === 'offer_extended' || isHired,
    };
  }

  return {
    key: statusKey,
    label: statusKey.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase()),
    description: 'Workflow stage updated.',
    type: 'pipeline',
    isTerminal: false,
    isNegative: false,
    requiresInterview: false,
    requiresOfferApproval: false,
  };
}

export function getStageStepIndex(stages: WorkflowStage[], statusKey: string): number {
  return getPipelineStages(stages).findIndex((s) => s.key === statusKey);
}

export function getAllowedTransitions(
  stages: WorkflowStage[],
  currentKey: string,
  defaultWorkflow: WorkflowStage[] = SYSTEM_DEFAULT_WORKFLOW
): WorkflowStage[] {
  const current = findWorkflowStage(stages, currentKey, defaultWorkflow);
  if (current.isTerminal) return [];

  const pipeline = getPipelineStages(stages);
  const exits = getExitStages(stages);
  const idx = getStageStepIndex(stages, currentKey);
  const next: WorkflowStage[] = [];

  if (idx === -1) {
    pipeline.forEach((st) => {
      if (st.key !== currentKey) next.push(st);
    });
  } else if (pipeline[idx + 1]) {
    next.push(pipeline[idx + 1]);
  }

  exits.forEach((exitStage) => {
    if (exitStage.key !== currentKey) next.push(exitStage);
  });

  return next;
}

export function getStageTone(stage: WorkflowStage): StatusMeta['tone'] {
  if (stage.type === 'hired') return 'success';
  if (stage.type === 'exit') return stage.key === 'withdrawn' ? 'neutral' : 'danger';
  if (stage.requiresInterview) return 'warning';
  if (stage.requiresOfferApproval) return 'info';
  return 'info';
}

export function getAllDistinctStageOptions(data: AppData): Array<{ key: string; label: string }> {
  const map = new Map<string, string>();
  data.settings.defaultWorkflow.forEach((s) => map.set(s.key, s.label));
  data.jobs.forEach((j) => {
    if (!j.useDefaultWorkflow && Array.isArray(j.customWorkflow)) {
      j.customWorkflow.forEach((s) => {
        if (!map.has(s.key)) map.set(s.key, s.label);
      });
    }
  });
  data.applications.forEach((a) => {
    if (!map.has(a.status)) {
      const stage = findWorkflowStage(resolveJobWorkflow(data, data.jobs.find((j) => j.id === a.jobId)), a.status, data.settings.defaultWorkflow);
      map.set(stage.key, stage.label);
    }
  });
  return Array.from(map.entries()).map(([key, label]) => ({ key, label }));
}

export function resolveJobApplicationForm(data: AppData, job?: JobRecord): HrmsFormRecord | undefined {
  if (job?.applicationFormId) {
    const linked = data.forms.find((f) => f.id === job.applicationFormId && f.status === 'active');
    if (linked) return linked;
  }
  return data.forms.find((f) => f.slug === 'job-application') ?? data.forms.find((f) => f.status === 'active');
}
