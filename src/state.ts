export type ApplicationStatusKey =
  | 'applied'
  | 'screening'
  | 'interview_scheduled'
  | 'technical_round'
  | 'offer_extended'
  | 'hired'
  | 'rejected'
  | 'withdrawn';

export interface StatusMeta {
  key: ApplicationStatusKey;
  label: string;
  description: string;
  allowedNext: ApplicationStatusKey[];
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

export const PIPELINE_STAGES: ApplicationStatusKey[] = [
  'applied',
  'screening',
  'interview_scheduled',
  'technical_round',
  'offer_extended',
  'hired',
];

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
}

export interface AppData {
  settings: SystemSettings;
  roles: RoleRecord[];
  jobs: JobRecord[];
  applications: ApplicationRecord[];
  activeRoleSlug: string;
}

const STORAGE_KEY = 'company_hrms_laravel_state_v3';

export function createInitialData(): AppData {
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
        ],
      },
      {
        id: 5,
        name: 'Interviewer',
        slug: 'interviewer',
        description: 'Read-only access to assigned candidate dossiers and interview feedback.',
        isSystem: false,
        usersCount: 8,
        permissions: ['dashboard.view', 'jobs.view', 'applications.view'],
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
