<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use Illuminate\Database\Seeder;

class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            // Dashboard
            ['module' => 'dashboard', 'name' => 'View Dashboard', 'slug' => 'dashboard.view', 'description' => 'Access HR metrics and recruitment overview'],

            // Roles & Permissions
            ['module' => 'roles', 'name' => 'View Roles', 'slug' => 'roles.view', 'description' => 'View roles and permission assignments'],
            ['module' => 'roles', 'name' => 'Create Roles', 'slug' => 'roles.create', 'description' => 'Create custom organizational roles'],
            ['module' => 'roles', 'name' => 'Edit Roles', 'slug' => 'roles.edit', 'description' => 'Modify role permissions'],
            ['module' => 'roles', 'name' => 'Delete Roles', 'slug' => 'roles.delete', 'description' => 'Remove non-system roles'],

            // Jobs
            ['module' => 'jobs', 'name' => 'View Jobs', 'slug' => 'jobs.view', 'description' => 'List and view job postings and applicant counts'],
            ['module' => 'jobs', 'name' => 'Create Jobs', 'slug' => 'jobs.create', 'description' => 'Publish new job openings'],
            ['module' => 'jobs', 'name' => 'Edit Jobs', 'slug' => 'jobs.edit', 'description' => 'Modify job descriptions and details'],
            ['module' => 'jobs', 'name' => 'Toggle Job Status', 'slug' => 'jobs.toggle_status', 'description' => 'Activate or deactivate job postings'],
            ['module' => 'jobs', 'name' => 'Delete Jobs', 'slug' => 'jobs.delete', 'description' => 'Delete job openings'],

            // Applications
            ['module' => 'applications', 'name' => 'View Applications', 'slug' => 'applications.view', 'description' => 'Inspect candidate submissions and resumes'],
            ['module' => 'applications', 'name' => 'Update Application Status', 'slug' => 'applications.update_status', 'description' => 'Advance or reject candidates in the hiring workflow'],
            ['module' => 'applications', 'name' => 'Schedule Interviews', 'slug' => 'applications.schedule_interview', 'description' => 'Assign interview slots and interviewers'],
            ['module' => 'applications', 'name' => 'Approve Offers & Hire', 'slug' => 'applications.approve_offer', 'description' => 'Extend job offers and mark candidates hired'],

            // Forms & Workflow Automation
            ['module' => 'forms', 'name' => 'View Forms & Entries', 'slug' => 'forms.view', 'description' => 'Access HRMS forms, confirmations, notifications, and submissions'],
            ['module' => 'forms', 'name' => 'Manage Forms & Workflow Rules', 'slug' => 'forms.manage', 'description' => 'Create/edit forms, confirmations, notifications, and workflow steps'],
            ['module' => 'workflows', 'name' => 'Workflow Inbox & Tasks', 'slug' => 'workflows.inbox', 'description' => 'Act on assigned approval, user input, and form submission steps'],
            ['module' => 'workflows', 'name' => 'Workflow Status & Activity', 'slug' => 'workflows.status', 'description' => 'Monitor workflow entries, status tables, and activity logs'],
            ['module' => 'workflows', 'name' => 'Workflow Reports & Analytics', 'slug' => 'workflows.reports', 'description' => 'View workflow turnaround metrics and approval performance reports'],

            // Settings
            ['module' => 'settings', 'name' => 'View Settings', 'slug' => 'settings.view', 'description' => 'View Firebase OTP, SMTP, and Redis configuration'],
            ['module' => 'settings', 'name' => 'Manage Settings', 'slug' => 'settings.manage', 'description' => 'Update Firebase OTP, SMTP, Redis, and company details'],
        ];

        $permissionIds = [];
        foreach ($permissions as $item) {
            $perm = Permission::updateOrCreate(['slug' => $item['slug']], $item);
            $permissionIds[$item['slug']] = $perm->id;
        }

        $roleDefinitions = [
            'super-admin' => [
                'name' => 'Super Admin',
                'description' => 'Unrestricted access to all HRMS modules, RBAC, and system settings.',
                'is_system' => true,
                'permissions' => array_keys($permissionIds),
            ],
            'hr-manager' => [
                'name' => 'HR Manager',
                'description' => 'Manages job postings, forms, hiring workflow approvals, offers, and HR analytics.',
                'is_system' => true,
                'permissions' => [
                    'dashboard.view', 'roles.view',
                    'jobs.view', 'jobs.create', 'jobs.edit', 'jobs.toggle_status',
                    'applications.view', 'applications.update_status', 'applications.schedule_interview', 'applications.approve_offer',
                    'forms.view', 'forms.manage', 'workflows.inbox', 'workflows.status', 'workflows.reports',
                    'settings.view',
                ],
            ],
            'recruiter' => [
                'name' => 'Talent Recruiter',
                'description' => 'Publishes jobs, screens candidates, and acts on recruitment workflow tasks.',
                'is_system' => false,
                'permissions' => [
                    'dashboard.view',
                    'jobs.view', 'jobs.create', 'jobs.edit', 'jobs.toggle_status',
                    'applications.view', 'applications.update_status', 'applications.schedule_interview',
                    'forms.view', 'workflows.inbox', 'workflows.status',
                ],
            ],
            'hiring-manager' => [
                'name' => 'Hiring Manager',
                'description' => 'Reviews shortlisted applicants, conducts interviews, and approves workflow tasks.',
                'is_system' => false,
                'permissions' => [
                    'dashboard.view',
                    'jobs.view',
                    'applications.view', 'applications.update_status', 'applications.approve_offer',
                    'forms.view', 'workflows.inbox', 'workflows.status',
                ],
            ],
            'interviewer' => [
                'name' => 'Interviewer',
                'description' => 'Read-only access to assigned candidate dossiers and interview feedback.',
                'is_system' => false,
                'permissions' => [
                    'dashboard.view',
                    'jobs.view',
                    'applications.view',
                    'workflows.inbox',
                ],
            ],
        ];

        foreach ($roleDefinitions as $slug => $config) {
            $role = Role::updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $config['name'],
                    'description' => $config['description'],
                    'is_system' => $config['is_system'],
                ]
            );
            $syncIds = array_map(fn ($p) => $permissionIds[$p], $config['permissions']);
            $role->permissions()->sync($syncIds);
        }

        // Seed default Settings keys (Company Info, Appearance, and Firebase OTP)
        $defaultSettings = [
            ['group' => 'company', 'key' => 'company_name', 'value' => config('app.name', 'Company HRMS'), 'is_encrypted' => false],
            ['group' => 'company', 'key' => 'company_tagline', 'value' => 'Modern People Operations & Talent Acquisition', 'is_encrypted' => false],
            ['group' => 'company', 'key' => 'company_email', 'value' => '', 'is_encrypted' => false],
            ['group' => 'company', 'key' => 'company_phone', 'value' => '', 'is_encrypted' => false],
            ['group' => 'company', 'key' => 'company_website', 'value' => '', 'is_encrypted' => false],
            ['group' => 'company', 'key' => 'company_address', 'value' => '', 'is_encrypted' => false],
            ['group' => 'company', 'key' => 'company_logo', 'value' => '', 'is_encrypted' => false],
            ['group' => 'appearance', 'key' => 'ui_theme', 'value' => 'slate-cobalt', 'is_encrypted' => false],
            ['group' => 'appearance', 'key' => 'login_style', 'value' => 'split-brand', 'is_encrypted' => false],
            ['group' => 'appearance', 'key' => 'menu_style', 'value' => 'sidebar-light', 'is_encrypted' => false],
            ['group' => 'firebase', 'key' => 'firebase_otp_enabled', 'value' => '1', 'is_encrypted' => false],
            ['group' => 'firebase', 'key' => 'firebase_api_key', 'value' => '', 'is_encrypted' => false],
            ['group' => 'firebase', 'key' => 'firebase_auth_domain', 'value' => '', 'is_encrypted' => false],
            ['group' => 'firebase', 'key' => 'firebase_project_id', 'value' => '', 'is_encrypted' => false],
            ['group' => 'firebase', 'key' => 'firebase_storage_bucket', 'value' => '', 'is_encrypted' => false],
            ['group' => 'firebase', 'key' => 'firebase_messaging_sender_id', 'value' => '', 'is_encrypted' => false],
            ['group' => 'firebase', 'key' => 'firebase_app_id', 'value' => '', 'is_encrypted' => false],
        ];

        foreach ($defaultSettings as $setting) {
            Setting::firstOrCreate(['key' => $setting['key']], $setting);
        }
    }
}
