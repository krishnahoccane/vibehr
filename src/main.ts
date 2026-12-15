import './index.css';
import { LARAVEL_FILES, downloadLaravelProjectBundle } from './laravelFiles.ts';
import {
  ALL_PERMISSIONS,
  PIPELINE_STAGES,
  WORKFLOW_STATUSES,
  createInitialData,
  getActiveRole,
  hasPermission,
  loadAppData,
  saveAppData,
  type AppData,
  type ApplicationRecord,
  type ApplicationStatusKey,
  type JobRecord,
  type RoleRecord,
} from './state.ts';

type WorkspaceView =
  | 'dashboard'
  | 'jobs'
  | 'job_form'
  | 'applications'
  | 'application_detail'
  | 'roles'
  | 'role_form'
  | 'settings'
  | 'installer'
  | 'careers'
  | 'careers_apply'
  | 'careers_track'
  | 'laravel_code';

interface UiState {
  view: WorkspaceView;
  installerStep: 1 | 2 | 3 | 4 | 5;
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
  otpMobile: string;
  otpSentCode: string | null;
  otpVerified: boolean;
  otpMessage: string;
}

let appData: AppData = loadAppData();

const ui: UiState = {
  view: 'dashboard',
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
  otpMobile: '',
  otpSentCode: null,
  otpVerified: false,
  otpMessage: '',
};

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

function getBreadcrumb(): string {
  const map: Record<WorkspaceView, string> = {
    dashboard: 'HR Workspace / Dashboard',
    jobs: 'HR Workspace / Jobs',
    job_form: ui.editingJobId ? 'HR Workspace / Jobs / Edit Opening' : 'HR Workspace / Jobs / Create Opening',
    applications: 'HR Workspace / Applications',
    application_detail: 'HR Workspace / Applications / Candidate Workflow',
    roles: 'HR Workspace / Roles & Permissions',
    role_form: ui.editingRoleId ? 'HR Workspace / Roles / Edit Role' : 'HR Workspace / Roles / Create Role',
    settings: 'HR Workspace / System Settings',
    installer: `Setup Wizard / Step ${ui.installerStep} of 5`,
    careers: 'Public Portal / Open Positions',
    careers_apply: 'Public Portal / Candidate Application',
    careers_track: 'Public Portal / Real-Time Status Tracker',
    laravel_code: `Laravel 11 & MySQL Source / ${ui.selectedSourcePath}`,
  };
  return map[ui.view];
}

function renderHeaderActions(): string {
  if (ui.view === 'dashboard' || ui.view === 'jobs') {
    if (!hasPermission(appData, 'jobs.create')) return '';
    return `<button type="button" data-action="new-job" class="px-4 py-2 bg-blue-700 text-white text-xs font-medium rounded-md hover:bg-blue-800 transition-colors whitespace-nowrap shrink-0">Create Job</button>`;
  }
  if (ui.view === 'roles') {
    if (!hasPermission(appData, 'roles.create')) return '';
    return `<button type="button" data-action="new-role" class="px-4 py-2 bg-blue-700 text-white text-xs font-medium rounded-md hover:bg-blue-800 transition-colors whitespace-nowrap shrink-0">Create Role</button>`;
  }
  if (ui.view === 'careers' || ui.view === 'careers_apply') {
    return `<button type="button" data-nav="careers_track" class="px-4 py-2 border border-slate-300 bg-white text-slate-800 text-xs font-medium rounded-md hover:bg-slate-50 transition-colors whitespace-nowrap shrink-0">Track Application</button>`;
  }
  if (ui.view === 'laravel_code') {
    return `<button type="button" data-action="download-laravel" class="px-4 py-2 bg-slate-900 text-white text-xs font-medium rounded-md hover:bg-slate-800 transition-colors whitespace-nowrap shrink-0">Download Laravel Bundle (.sh)</button>`;
  }
  return '';
}

function renderSidebar(): string {
  const activeRole = getActiveRole(appData);
  const navBtn = (view: WorkspaceView, label: string, perm?: string): string => {
    const allowed = !perm || hasPermission(appData, perm);
    const active =
      ui.view === view ||
      (view === 'jobs' && ui.view === 'job_form') ||
      (view === 'applications' && ui.view === 'application_detail') ||
      (view === 'roles' && ui.view === 'role_form') ||
      (view === 'careers' && ui.view === 'careers_apply');

    if (!allowed) {
      return `<div class="px-3 py-2 text-sm text-slate-400 cursor-not-allowed flex items-center justify-between" title="Restricted for role: ${esc(activeRole.name)}">
        <span>${esc(label)}</span>
        <span class="text-[11px]">Locked</span>
      </div>`;
    }

    return `<button type="button" data-nav="${view}" class="w-full text-left px-3 py-2 rounded-md text-sm font-medium transition-colors whitespace-nowrap ${
      active
        ? 'bg-slate-900 text-white'
        : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'
    }">${esc(label)}</button>`;
  };

  return `
    <aside class="w-64 bg-white border-r border-slate-200 flex flex-col shrink-0 min-h-screen">
      <div class="h-16 px-6 flex items-center border-b border-slate-200">
        <button type="button" data-nav="dashboard" class="font-display text-lg font-bold tracking-tight text-slate-900 whitespace-nowrap">
          Meridian HRMS
        </button>
      </div>

      <div class="flex-1 px-3 py-5 space-y-6 overflow-y-auto">
        <div>
          <div class="px-3 mb-2 text-xs font-medium text-slate-400">HR Administration</div>
          <nav class="space-y-1">
            ${navBtn('dashboard', 'Dashboard', 'dashboard.view')}
            ${navBtn('jobs', 'Jobs', 'jobs.view')}
            ${navBtn('applications', 'Applications', 'applications.view')}
            ${navBtn('roles', 'Roles & Permissions', 'roles.view')}
            ${navBtn('settings', 'Settings & Firebase OTP', 'settings.view')}
          </nav>
        </div>

        <div>
          <div class="px-3 mb-2 text-xs font-medium text-slate-400">Candidate Front End</div>
          <nav class="space-y-1">
            ${navBtn('careers', 'Public Careers Portal')}
            ${navBtn('careers_track', 'Real-Time Status Tracker')}
          </nav>
        </div>

        <div>
          <div class="px-3 mb-2 text-xs font-medium text-slate-400">Deployment &amp; Codebase</div>
          <nav class="space-y-1">
            ${navBtn('installer', '5-Step Setup Wizard')}
            ${navBtn('laravel_code', `Laravel + MySQL Code (${LARAVEL_FILES.length})`)}
          </nav>
        </div>
      </div>

      <div class="p-4 border-t border-slate-200 bg-slate-50/60 space-y-2.5">
        <div class="text-xs text-slate-500">Preview as RBAC Role</div>
        <select id="active-role-switcher" aria-label="Active RBAC role" class="w-full px-2.5 py-1.5 bg-white border border-slate-300 rounded-md text-xs font-medium text-slate-800">
          ${appData.roles
            .map(
              (r) =>
                `<option value="${esc(r.slug)}" ${r.slug === appData.activeRoleSlug ? 'selected' : ''}>${esc(r.name)} (${r.permissions.length} perms)</option>`
            )
            .join('')}
        </select>
        <div class="text-xs text-slate-600 pt-1">
          <div class="font-medium text-slate-900 truncate">${esc(appData.settings.superAdmin.name)}</div>
          <div class="text-slate-500 truncate">${esc(appData.settings.superAdmin.email)}</div>
        </div>
      </div>
    </aside>
  `;
}

function renderDashboardView(): string {
  const activeJobs = appData.jobs.filter((j) => j.status === 'active').length;
  const inactiveJobs = appData.jobs.filter((j) => j.status === 'inactive').length;
  const totalApps = appData.applications.length;
  const interviews = appData.applications.filter((a) => a.status === 'interview_scheduled').length;
  const offers = appData.applications.filter((a) => a.status === 'offer_extended').length;
  const hired = appData.applications.filter((a) => a.status === 'hired').length;

  const recentApps = [...appData.applications].sort((a, b) => b.id - a.id).slice(0, 6);
  const topJobs = [...appData.jobs]
    .map((j) => ({ job: j, count: getApplicantCount(j.id) }))
    .sort((a, b) => b.count - a.count);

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
                    const meta = WORKFLOW_STATUSES[app.status];
                    return `
                      <tr class="hover:bg-slate-50">
                        <td class="px-6 py-3">
                          <button type="button" data-open-app="${app.id}" class="font-medium text-slate-900 hover:text-blue-700 text-left">${esc(app.fullName)}</button>
                          <div class="font-mono text-xs text-slate-500 tabular-nums">${esc(app.trackingCode)}</div>
                        </td>
                        <td class="px-4 py-3 text-slate-700">${esc(job?.title ?? 'Unknown')}</td>
                        <td class="px-4 py-3 text-xs font-medium ${toneTextClass(meta.tone)}">${esc(meta.label)}</td>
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
          <h2 class="font-display text-base font-semibold text-slate-900 mb-4">Hiring Workflow Funnel</h2>
          <div class="space-y-3.5">
            ${PIPELINE_STAGES.map((stageKey) => {
              const meta = WORKFLOW_STATUSES[stageKey];
              const count = appData.applications.filter((a) => a.status === stageKey).length;
              const pct = totalApps > 0 ? Math.round((count / totalApps) * 100) : 0;
              return `
                <div>
                  <div class="flex items-center justify-between text-xs mb-1">
                    <span class="text-slate-700 font-medium">${esc(meta.label)}</span>
                    <span class="font-mono tabular-nums text-slate-900">${count}</span>
                  </div>
                  <div class="h-2 bg-slate-100 rounded overflow-hidden">
                    <div class="h-full bg-blue-700" style="width: ${pct}%"></div>
                  </div>
                </div>
              `;
            }).join('')}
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
                        return `
                          <tr class="hover:bg-slate-50">
                            <td class="px-6 py-4">
                              <div class="font-medium text-slate-900">${esc(job.title)}</div>
                              <div class="text-xs text-slate-500 mt-0.5 flex items-center gap-2">
                                <span class="font-mono">${esc(job.code)}</span>
                                <span>·</span>
                                <span>${esc(employmentLabel(job.employmentType))}</span>
                                <span>·</span>
                                <span>${esc(workModeLabel(job.workMode))}</span>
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
            ${Object.values(WORKFLOW_STATUSES)
              .map(
                (st) =>
                  `<option value="${st.key}" ${ui.appStatusFilter === st.key ? 'selected' : ''}>${esc(st.label)}</option>`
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
                        const meta = WORKFLOW_STATUSES[app.status];
                        return `
                          <tr class="hover:bg-slate-50">
                            <td class="px-6 py-4">
                              <div class="font-medium text-slate-900">${esc(app.fullName)}</div>
                              <div class="text-xs text-slate-500 mt-0.5"><span class="font-mono">${esc(app.trackingCode)}</span> · ${esc(app.email)}</div>
                            </td>
                            <td class="px-4 py-4 text-slate-700">${esc(job?.title ?? 'Unknown')}</td>
                            <td class="px-4 py-4 text-xs">
                              <div class="font-mono text-slate-800">${esc(app.mobileNumber)}</div>
                              <div class="${app.mobileVerified ? 'text-emerald-700' : 'text-amber-700'}">${app.mobileVerified ? 'Firebase OTP Verified' : 'Not Verified'}</div>
                            </td>
                            <td class="px-4 py-4 text-xs font-semibold ${toneTextClass(meta.tone)}">${esc(meta.label)}</td>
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
  const meta = WORKFLOW_STATUSES[app.status];
  const canUpdate = hasPermission(appData, 'applications.update_status');
  const canApproveOffer = hasPermission(appData, 'applications.approve_offer');

  const allowedTransitions = meta.allowedNext.filter((nextKey) => {
    if ((nextKey === 'offer_extended' || nextKey === 'hired') && !canApproveOffer) {
      return false;
    }
    return true;
  });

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
                <p class="text-sm text-slate-600 mt-0.5">${esc(job?.title ?? 'Unknown Role')} · <span class="font-mono text-xs">${esc(app.trackingCode)}</span></p>
              </div>
              <div class="text-right">
                <div class="text-xs text-slate-500">Current Workflow Stage</div>
                <div class="text-sm font-semibold ${toneTextClass(meta.tone)}">${esc(meta.label)}</div>
              </div>
            </div>

            <ol class="grid grid-cols-3 md:grid-cols-6 gap-2 mb-6">
              ${PIPELINE_STAGES.map((stKey, idx) => {
                const stMeta = WORKFLOW_STATUSES[stKey];
                const reached = meta.stepIndex >= idx && meta.stepIndex !== -1;
                return `
                  <li class="border rounded-md p-2 text-xs ${
                    reached
                      ? 'border-blue-700 bg-blue-50 text-blue-900 font-semibold'
                      : 'border-slate-200 bg-slate-50 text-slate-500'
                  }">
                    <div class="font-mono text-[10px]">0${idx + 1}</div>
                    <div class="truncate mt-0.5">${esc(stMeta.label)}</div>
                  </li>
                `;
              }).join('')}
            </ol>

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
                <dt class="text-xs text-slate-500">Experience &amp; Company</dt>
                <dd class="text-slate-900 mt-0.5">${app.experienceYears} years${app.currentCompany ? ` · ${esc(app.currentCompany)}` : ''}</dd>
              </div>
              <div>
                <dt class="text-xs text-slate-500">Expected Compensation</dt>
                <dd class="text-slate-900 mt-0.5 font-mono">${esc(app.expectedSalary || 'Not specified')}</dd>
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
          </div>

          <div class="bg-white border border-slate-200 rounded-lg p-6">
            <h2 class="font-display text-base font-semibold text-slate-900 mb-4">Workflow Audit Trail</h2>
            <ol class="space-y-4">
              ${app.history
                .map((h) => {
                  const st = WORKFLOW_STATUSES[h.toStatus];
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
          <p class="text-xs text-slate-500 mt-1 mb-4">Enforced state machine: only valid next stages from <strong>${esc(meta.label)}</strong> are permitted.</p>

          ${
            !canUpdate
              ? `<div class="p-4 border border-amber-200 bg-amber-50 text-amber-800 text-xs rounded-md">Your current role (${esc(getActiveRole(appData).name)}) has read-only access to applications. Switch role in sidebar to update workflow.</div>`
              : allowedTransitions.length === 0
                ? `<div class="p-4 border border-slate-200 bg-slate-50 text-slate-600 text-sm rounded-md">This application is in a terminal workflow stage (${esc(meta.label)}).</div>`
                : `
                  <form id="workflow-transition-form" data-app-id="${app.id}" class="space-y-4">
                    <div>
                      <label class="block text-xs font-medium text-slate-700 mb-1">Transition To Stage</label>
                      <select name="toStatus" required class="w-full px-3 py-2 border border-slate-300 bg-white rounded-md text-sm">
                        ${allowedTransitions
                          .map((nextKey) => `<option value="${nextKey}">${esc(WORKFLOW_STATUSES[nextKey].label)}</option>`)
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
  const { firebase, smtp, redis, companyName } = appData.settings;
  const canManage = hasPermission(appData, 'settings.manage');

  return `
    <div class="max-w-4xl space-y-6">
      <div>
        <h1 class="font-display text-2xl font-bold tracking-tight text-slate-900">System Settings</h1>
        <p class="text-sm text-slate-500 mt-1">Configure Firebase Phone Auth OTP for applicant verification, SMTP mail, and optional Redis caching.</p>
      </div>

      ${!canManage ? `<div class="px-4 py-3 border border-amber-200 bg-amber-50 text-amber-800 text-xs rounded-md">Read-only mode: current RBAC role (${esc(getActiveRole(appData).name)}) cannot modify system settings.</div>` : ''}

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
            ? `<div class="flex justify-end pt-2"><button type="submit" class="px-5 py-2 bg-blue-700 text-white text-sm font-medium rounded-md hover:bg-blue-800">Save Firebase OTP Settings</button></div>`
            : ''
        }
      </form>

      <form id="infra-settings-form" class="bg-white border border-slate-200 rounded-lg p-6 space-y-5">
        <div class="border-b border-slate-200 pb-4">
          <h2 class="font-display text-base font-semibold text-slate-900">Company, SMTP &amp; Optional Redis</h2>
          <p class="text-xs text-slate-500 mt-0.5">Values written to Laravel <code>.env</code> via <code>EnvWriterService</code>.</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Company Name</label>
            <input type="text" name="companyName" value="${esc(companyName)}" ${!canManage ? 'readonly' : ''} class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">SMTP Host &amp; Port</label>
            <div class="flex gap-2">
              <input type="text" name="smtpHost" value="${esc(smtp.host)}" ${!canManage ? 'readonly' : ''} class="flex-1 px-3 py-2 border border-slate-300 rounded-md text-sm" />
              <input type="number" name="smtpPort" value="${smtp.port}" ${!canManage ? 'readonly' : ''} class="w-24 px-3 py-2 border border-slate-300 rounded-md text-sm font-mono" />
            </div>
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">SMTP From Email</label>
            <input type="email" name="smtpFrom" value="${esc(smtp.fromAddress)}" ${!canManage ? 'readonly' : ''} class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Redis Cache Driver (Optional)</label>
            <div class="flex items-center gap-3 pt-2">
              <label class="flex items-center gap-2 text-xs text-slate-700">
                <input type="checkbox" name="redisEnabled" ${redis.enabled ? 'checked' : ''} ${!canManage ? 'disabled' : ''} class="rounded border-slate-300" />
                Enable Redis (${esc(redis.host)}:${redis.port})
              </label>
            </div>
          </div>
        </div>

        ${
          canManage
            ? `<div class="flex items-center justify-between pt-2">
                <button type="button" data-action="reset-demo" class="text-xs text-slate-500 hover:text-red-700 hover:underline">Reset Preview Data</button>
                <button type="submit" class="px-5 py-2 bg-slate-900 text-white text-sm font-medium rounded-md hover:bg-slate-800">Save Infrastructure Settings</button>
              </div>`
            : ''
        }
      </form>
    </div>
  `;
}

function renderInstallerView(): string {
  const step = ui.installerStep;
  const steps = [
    { num: 1, label: 'Prerequisites' },
    { num: 2, label: 'MySQL Database' },
    { num: 3, label: 'Redis (Optional)' },
    { num: 4, label: 'SMTP Mail' },
    { num: 5, label: 'Super Admin' },
  ];

  const { db, redis, smtp, superAdmin, companyName } = appData.settings;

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
        <button type="button" data-installer-goto="2" class="px-5 py-2.5 bg-blue-700 text-white text-sm font-medium rounded-md hover:bg-blue-800">Continue to MySQL Setup</button>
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
          <button type="submit" class="px-5 py-2.5 bg-blue-700 text-white text-sm font-medium rounded-md hover:bg-blue-800">Test MySQL &amp; Run Migrations</button>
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
            <button type="submit" class="px-5 py-2.5 bg-blue-700 text-white text-sm font-medium rounded-md hover:bg-blue-800">Connect Redis</button>
          </div>
        </div>
      </form>
    `;
  } else if (step === 4) {
    body = `
      <h2 class="font-display text-lg font-semibold text-slate-900">Step 4: SMTP Mail Credentials</h2>
      <p class="text-sm text-slate-500 mt-1 mb-5">Configure outbound SMTP used to send interview schedules and candidate workflow updates.</p>
      <form id="installer-step4-form" class="space-y-4">
        <div class="grid grid-cols-3 gap-4">
          <div class="col-span-2">
            <label class="block text-xs font-medium text-slate-700 mb-1">SMTP Host</label>
            <input type="text" name="host" value="${esc(smtp.host)}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Port</label>
            <input type="number" name="port" value="${smtp.port}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono" />
          </div>
        </div>
        <div class="grid grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">SMTP Username</label>
            <input type="text" name="username" value="${esc(smtp.username)}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">SMTP Password</label>
            <input type="password" name="password" value="••••••••" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
        </div>
        <div class="grid grid-cols-3 gap-4">
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Encryption</label>
            <select name="encryption" class="w-full px-3 py-2 border border-slate-300 bg-white rounded-md text-sm">
              <option value="tls" ${smtp.encryption === 'tls' ? 'selected' : ''}>TLS</option>
              <option value="ssl" ${smtp.encryption === 'ssl' ? 'selected' : ''}>SSL</option>
              <option value="none" ${smtp.encryption === 'none' ? 'selected' : ''}>None</option>
            </select>
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">From Address</label>
            <input type="email" name="fromAddress" value="${esc(smtp.fromAddress)}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">From Name</label>
            <input type="text" name="fromName" value="${esc(smtp.fromName)}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
        </div>
        <div class="flex items-center justify-between pt-4 border-t border-slate-200">
          <button type="button" data-installer-goto="3" class="text-sm text-slate-600 hover:text-slate-900">Back</button>
          <button type="submit" class="px-5 py-2.5 bg-blue-700 text-white text-sm font-medium rounded-md hover:bg-blue-800">Verify SMTP &amp; Continue</button>
        </div>
      </form>
    `;
  } else {
    body = `
      <h2 class="font-display text-lg font-semibold text-slate-900">Step 5: Create Super Admin Account</h2>
      <p class="text-sm text-slate-500 mt-1 mb-5">Creates the primary Super Admin user in MySQL and writes <code>storage/installed</code> to lock the installer.</p>
      <form id="installer-step5-form" class="space-y-4">
        <div>
          <label class="block text-xs font-medium text-slate-700 mb-1">Company Name</label>
          <input type="text" name="companyName" value="${esc(companyName)}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
        </div>
        <div class="grid grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Super Admin Full Name</label>
            <input type="text" name="name" value="${esc(superAdmin.name)}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Work Email</label>
            <input type="email" name="email" value="${esc(superAdmin.email)}" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
        </div>
        <div class="grid grid-cols-2 gap-4">
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Password</label>
            <input type="password" name="password" value="Meridian2026!" minlength="8" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
          <div>
            <label class="block text-xs font-medium text-slate-700 mb-1">Confirm Password</label>
            <input type="password" name="passwordConfirm" value="Meridian2026!" minlength="8" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
          </div>
        </div>
        <div class="flex items-center justify-between pt-4 border-t border-slate-200">
          <button type="button" data-installer-goto="4" class="text-sm text-slate-600 hover:text-slate-900">Back</button>
          <button type="submit" class="px-5 py-2.5 bg-blue-700 text-white text-sm font-medium rounded-md hover:bg-blue-800">Finish Setup &amp; Open Dashboard</button>
        </div>
      </form>
    `;
  }

  return `
    <div class="max-w-3xl space-y-6">
      <div>
        <h1 class="font-display text-2xl font-bold tracking-tight text-slate-900">5-Step Laravel Installation Setup</h1>
        <p class="text-sm text-slate-500 mt-1">Interactive walkthrough of <code>/install</code> backed by <code>InstallController.php</code> and Blade templates.</p>
      </div>

      <ol class="grid grid-cols-5 gap-2">
        ${steps
          .map(
            (s) => `
          <li>
            <button type="button" data-installer-goto="${s.num}" class="w-full text-left border rounded-md px-3 py-2.5 text-xs transition-colors ${
              s.num === step
                ? 'border-blue-700 bg-white text-slate-900 font-semibold'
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

function renderCareersView(): string {
  const activeJobs = appData.jobs.filter((j) => j.status === 'active');
  return `
    <div class="space-y-6">
      <div class="pb-6 border-b border-slate-200 flex flex-wrap items-end justify-between gap-4">
        <div class="max-w-2xl">
          <h1 class="font-display text-2xl font-bold tracking-tight text-slate-900 text-balance">Open Positions at ${esc(appData.settings.companyName)}</h1>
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
                <button type="button" data-apply-job="${job.id}" class="px-5 py-2.5 bg-blue-700 text-white text-sm font-medium rounded-md hover:bg-blue-800 whitespace-nowrap shrink-0">
                  Apply Now
                </button>
              </div>
            `
                )
                .join('')
        }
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
  const otpRequired = appData.settings.firebase.otpEnabled;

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

        <div class="lg:col-span-3 bg-white border border-slate-200 rounded-lg p-7">
          <h2 class="font-display text-xl font-semibold text-slate-900">Candidate Application Form</h2>
          <p class="text-sm text-slate-500 mt-1 mb-6">
            ${
              otpRequired
                ? `Mobile verification via Firebase Phone Auth (${esc(appData.settings.firebase.projectId || 'Configure in Settings')}) is required before submitting.`
                : 'Mobile OTP is currently disabled in System Settings.'
            }
          </p>

          <form id="candidate-apply-form" data-job-id="${job.id}" class="space-y-5">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Full Name</label>
                <input type="text" name="fullName" required placeholder="Jordan Taylor" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
              </div>
              <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Email Address</label>
                <input type="email" name="email" required placeholder="jordan@example.com" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
              </div>
            </div>

            <div class="border border-slate-200 rounded-md p-4 bg-slate-50/70 space-y-3">
              <div class="flex items-center justify-between gap-2">
                <label class="block text-xs font-semibold text-slate-800">Mobile Number (E.164 format)</label>
                <span class="text-xs font-medium ${ui.otpVerified ? 'text-emerald-700' : otpRequired ? 'text-amber-700' : 'text-slate-500'}">
                  ${ui.otpVerified ? 'Firebase OTP Verified' : otpRequired ? 'OTP Verification Required' : 'OTP Optional'}
                </span>
              </div>
              <div class="flex gap-2">
                <input type="tel" name="mobileNumber" id="apply-mobile-input" value="${esc(ui.otpMobile)}" required placeholder="+14155552671" ${ui.otpVerified ? 'readonly' : ''} class="flex-1 px-3 py-2 border border-slate-300 bg-white rounded-md text-sm font-mono" />
                ${
                  otpRequired && !ui.otpVerified
                    ? `<button type="button" data-action="send-otp" class="px-4 py-2 bg-slate-900 text-white text-xs font-medium rounded-md hover:bg-slate-800 whitespace-nowrap">Send OTP</button>`
                    : ''
                }
              </div>

              ${
                otpRequired && ui.otpSentCode && !ui.otpVerified
                  ? `
                    <div class="flex gap-2 pt-1">
                      <input type="text" id="apply-otp-code" maxlength="6" placeholder="Enter 6-digit OTP" class="flex-1 px-3 py-2 border border-slate-300 bg-white rounded-md text-sm font-mono" />
                      <button type="button" data-action="verify-otp" class="px-4 py-2 bg-emerald-700 text-white text-xs font-medium rounded-md hover:bg-emerald-800 whitespace-nowrap">Verify OTP</button>
                    </div>
                  `
                  : ''
              }

              ${ui.otpMessage ? `<p class="text-xs text-slate-600">${esc(ui.otpMessage)}</p>` : ''}
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
              <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Experience (Years)</label>
                <input type="number" name="experienceYears" min="0" max="50" value="4" required class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm font-mono" />
              </div>
              <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Current Company</label>
                <input type="text" name="currentCompany" placeholder="Acme Corp" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
              </div>
              <div>
                <label class="block text-xs font-medium text-slate-700 mb-1">Expected Salary</label>
                <input type="text" name="expectedSalary" placeholder="$125,000" class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
              </div>
            </div>

            <div>
              <label class="block text-xs font-medium text-slate-700 mb-1">Portfolio / LinkedIn URL</label>
              <input type="url" name="portfolioUrl" placeholder="https://github.com/..." class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm" />
            </div>

            <div>
              <label class="block text-xs font-medium text-slate-700 mb-1">Cover Note</label>
              <textarea name="coverLetter" rows="3" placeholder="Briefly describe your relevant experience..." class="w-full px-3 py-2 border border-slate-300 rounded-md text-sm"></textarea>
            </div>

            <button type="submit" ${otpRequired && !ui.otpVerified ? 'disabled' : ''} class="w-full py-2.5 px-5 bg-blue-700 text-white text-sm font-medium rounded-md hover:bg-blue-800 disabled:bg-slate-300 disabled:cursor-not-allowed">
              Submit Application &amp; Generate Tracking ID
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
  const meta = app ? WORKFLOW_STATUSES[app.status] : undefined;

  return `
    <div class="max-w-3xl space-y-6">
      <div>
        <h1 class="font-display text-2xl font-bold tracking-tight text-slate-900">Real-Time Application Status Tracker</h1>
        <p class="text-sm text-slate-600 mt-1">Candidates track live workflow updates using their unique Tracking ID (polled via <code>/careers/track/{code}/status.json</code> in Laravel).</p>
      </div>

      <form id="track-lookup-form" class="flex gap-2">
        <input type="text" name="code" value="${esc(ui.trackingCode)}" placeholder="APP-2026-48219" required class="flex-1 px-4 py-2.5 border border-slate-300 bg-white rounded-md text-sm font-mono uppercase" />
        <button type="submit" class="px-5 py-2.5 bg-slate-900 text-white text-sm font-medium rounded-md hover:bg-slate-800 whitespace-nowrap">Track Status</button>
      </form>

      <div class="text-xs text-slate-500 flex flex-wrap items-center gap-2">
        <span>Sample tracking IDs:</span>
        ${appData.applications
          .slice(0, 4)
          .map(
            (a) =>
              `<button type="button" data-track-code="${esc(a.trackingCode)}" class="font-mono text-blue-700 hover:underline">${esc(a.trackingCode)}</button>`
          )
          .join('<span>·</span>')}
      </div>

      ${
        app && meta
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
              <div class="text-base font-semibold ${toneTextClass(meta.tone)}">${esc(meta.label)}</div>
              <div class="text-xs text-slate-500 mt-0.5">Live synced with HR workflow</div>
            </div>
          </div>

          <ol class="grid grid-cols-2 md:grid-cols-6 gap-2">
            ${PIPELINE_STAGES.map((stKey, idx) => {
              const st = WORKFLOW_STATUSES[stKey];
              const done = meta.stepIndex >= idx && meta.stepIndex !== -1;
              return `
                <li class="border rounded-md p-2.5 text-xs ${
                  done ? 'border-blue-700 bg-blue-50 text-blue-900 font-semibold' : 'border-slate-200 bg-slate-50 text-slate-500'
                }">
                  <div class="font-mono text-[10px]">0${idx + 1}</div>
                  <div class="mt-0.5 leading-snug">${esc(st.label)}</div>
                </li>
              `;
            }).join('')}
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
                .map(
                  (h) => `
                  <li class="p-4">
                    <div class="flex items-center justify-between text-xs">
                      <span class="font-semibold text-slate-900">${esc(WORKFLOW_STATUSES[h.toStatus].label)}</span>
                      <span class="font-mono text-slate-500 tabular-nums">${esc(h.timestamp)}</span>
                    </div>
                    <p class="text-sm text-slate-600 mt-1">${esc(h.notes)}</p>
                  </li>
                `
                )
                .join('')}
            </ul>
          </div>
        </div>
      `
          : code
            ? `<div class="bg-white border border-slate-200 rounded-lg p-8 text-center text-sm text-slate-500">No application found for tracking code <span class="font-mono text-slate-900">${esc(code)}</span>.</div>`
            : ''
      }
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
    case 'roles':
      return renderRolesView();
    case 'role_form':
      return renderRoleFormView();
    case 'settings':
      return renderSettingsView();
    case 'installer':
      return renderInstallerView();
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

  const toastHtml = ui.toast
    ? `<div class="mb-6 px-4 py-3 rounded-md text-sm border ${
        ui.toast.type === 'error'
          ? 'border-red-200 bg-red-50 text-red-800'
          : ui.toast.type === 'info'
            ? 'border-blue-200 bg-blue-50 text-blue-800'
            : 'border-emerald-200 bg-emerald-50 text-emerald-800'
      }">${esc(ui.toast.message)}</div>`
    : '';

  root.innerHTML = `
    <div class="min-h-screen flex bg-slate-50 text-slate-900">
      ${renderSidebar()}
      <div class="flex-1 flex flex-col min-w-0">
        <header class="h-16 bg-white border-b border-slate-200 px-8 flex items-center justify-between gap-6 shrink-0">
          <div class="text-sm text-slate-500 truncate">${esc(getBreadcrumb())}</div>
          <div class="flex items-center gap-3 shrink-0">${renderHeaderActions()}</div>
        </header>
        <main class="flex-1 p-8 max-w-7xl w-full mx-auto">
          ${toastHtml}
          ${renderMainContent()}
        </main>
      </div>
    </div>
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

  const installerEl = target.closest<HTMLElement>('[data-installer-goto]');
  if (installerEl) {
    ui.installerStep = Number(installerEl.dataset.installerGoto) as 1 | 2 | 3 | 4 | 5;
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
    ui.editingJobId = Number(editJobEl.dataset.editJob);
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
      const mobileInput = document.getElementById('apply-mobile-input') as HTMLInputElement | null;
      const mobile = mobileInput?.value.trim() ?? '';
      if (!/^\+\d{8,15}$/.test(mobile)) {
        ui.otpMessage = 'Enter a valid international E.164 phone number (e.g. +14155552671).';
        render();
        return;
      }
      const generatedCode = String(Math.floor(100000 + Math.random() * 900000));
      ui.otpMobile = mobile;
      ui.otpSentCode = generatedCode;
      ui.otpMessage = `Firebase OTP dispatched to ${mobile}. Preview verification code: ${generatedCode}`;
      render();
    } else if (action === 'verify-otp') {
      const codeInput = document.getElementById('apply-otp-code') as HTMLInputElement | null;
      const entered = codeInput?.value.trim() ?? '';
      if (entered && entered === ui.otpSentCode) {
        ui.otpVerified = true;
        ui.otpMessage = 'Mobile number verified via Firebase OTP. You may now submit your application.';
        render();
      } else {
        ui.otpMessage = 'Invalid 6-digit OTP code. Please check the code and retry.';
        render();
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
      showToast('Downloaded meridian-hrms-laravel-mysql.sh bundle containing all Laravel & MySQL files.');
    } else if (action === 'reset-demo') {
      appData = createInitialData();
      saveAppData(appData);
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
  }
});

document.addEventListener('submit', (event) => {
  const form = event.target as HTMLFormElement | null;
  if (!form) return;
  event.preventDefault();
  const fd = new FormData(form);

  if (form.id === 'job-editor-form') {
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
    };

    if (ui.editingJobId) {
      const existing = getJobById(ui.editingJobId);
      if (existing) Object.assign(existing, payload);
      saveAppData(appData);
      ui.view = 'jobs';
      showToast(`Updated job "${payload.title}".`);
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
      showToast(`Published job opening "${payload.title}".`);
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

    const toStatus = String(fd.get('toStatus') ?? '') as ApplicationStatusKey;
    const notes = String(fd.get('notes') ?? '').trim() || WORKFLOW_STATUSES[toStatus].description;
    const interviewAt = String(fd.get('interviewAt') ?? '').trim();
    const interviewLocation = String(fd.get('interviewLocation') ?? '').trim();
    const visibleToCandidate = fd.get('visibleToCandidate') !== null;

    const allowed = WORKFLOW_STATUSES[app.status].allowedNext;
    if (!allowed.includes(toStatus)) {
      showToast('Invalid workflow transition.', 'error');
      return;
    }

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
    showToast(`Application ${app.trackingCode} moved to ${WORKFLOW_STATUSES[toStatus].label}. Real-time tracker updated.`);
    return;
  }

  if (form.id === 'candidate-apply-form') {
    const jobId = Number(form.dataset.jobId);
    const otpRequired = appData.settings.firebase.otpEnabled;
    if (otpRequired && !ui.otpVerified) {
      showToast('Please verify your mobile number with OTP first.', 'error');
      return;
    }

    const mobileNumber = String(fd.get('mobileNumber') ?? '').trim();
    if (appData.applications.some((a) => a.jobId === jobId && a.mobileNumber === mobileNumber)) {
      showToast('This mobile number has already applied for this position.', 'error');
      return;
    }

    const nextId = Math.max(0, ...appData.applications.map((a) => a.id)) + 1;
    const trackingCode = `APP-2026-${Math.floor(10000 + Math.random() * 89999)}`;

    const newApp: ApplicationRecord = {
      id: nextId,
      trackingCode,
      jobId,
      fullName: String(fd.get('fullName') ?? '').trim(),
      email: String(fd.get('email') ?? '').trim(),
      mobileNumber,
      mobileVerified: otpRequired,
      experienceYears: Number(fd.get('experienceYears') ?? 0),
      currentCompany: String(fd.get('currentCompany') ?? '').trim(),
      expectedSalary: String(fd.get('expectedSalary') ?? '').trim(),
      portfolioUrl: String(fd.get('portfolioUrl') ?? '').trim(),
      coverLetter: String(fd.get('coverLetter') ?? '').trim(),
      status: 'applied',
      createdAt: new Date().toISOString().slice(0, 10),
      history: [
        {
          fromStatus: null,
          toStatus: 'applied',
          notes: otpRequired
            ? 'Application submitted and mobile number verified via Firebase OTP.'
            : 'Application submitted via public careers portal.',
          visibleToCandidate: true,
          actor: 'Candidate Portal',
          timestamp: formatNow(),
        },
      ],
    };

    appData.applications.unshift(newApp);
    saveAppData(appData);

    ui.trackingCode = trackingCode;
    ui.otpMobile = '';
    ui.otpSentCode = null;
    ui.otpVerified = false;
    ui.otpMessage = '';
    ui.view = 'careers_track';
    showToast(`Application submitted! Tracking ID: ${trackingCode}`);
    return;
  }

  if (form.id === 'track-lookup-form') {
    ui.trackingCode = String(fd.get('code') ?? '').trim().toUpperCase();
    render();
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

  if (form.id === 'infra-settings-form') {
    appData.settings.companyName = String(fd.get('companyName') ?? '').trim() || appData.settings.companyName;
    appData.settings.smtp.host = String(fd.get('smtpHost') ?? '').trim();
    appData.settings.smtp.port = Number(fd.get('smtpPort') ?? 587);
    appData.settings.smtp.fromAddress = String(fd.get('smtpFrom') ?? '').trim();
    appData.settings.redis.enabled = fd.get('redisEnabled') !== null;
    saveAppData(appData);
    showToast('Company, SMTP, and Redis settings saved.');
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
    appData.settings.smtp = {
      host: String(fd.get('host') ?? '').trim(),
      port: Number(fd.get('port') ?? 587),
      username: String(fd.get('username') ?? '').trim(),
      encryption: String(fd.get('encryption') ?? 'tls') as 'tls' | 'ssl' | 'none',
      fromAddress: String(fd.get('fromAddress') ?? '').trim(),
      fromName: String(fd.get('fromName') ?? '').trim(),
      verified: true,
    };
    saveAppData(appData);
    ui.installerStep = 5;
    showToast('SMTP handshake verified and credentials saved.');
    return;
  }

  if (form.id === 'installer-step5-form') {
    const pass = String(fd.get('password') ?? '');
    const confirm = String(fd.get('passwordConfirm') ?? '');
    if (pass !== confirm) {
      showToast('Passwords do not match.', 'error');
      return;
    }
    appData.settings.companyName = String(fd.get('companyName') ?? '').trim();
    appData.settings.superAdmin = {
      name: String(fd.get('name') ?? '').trim(),
      email: String(fd.get('email') ?? '').trim(),
    };
    appData.settings.installed = true;
    saveAppData(appData);
    ui.view = 'dashboard';
    showToast('Super Admin created and installer locked. Welcome to Meridian HRMS.');
  }
});

render();
