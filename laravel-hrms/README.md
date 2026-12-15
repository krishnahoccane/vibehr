# Meridian HRMS (Laravel 12/13 + MySQL)

A complete Human Resource Management & Recruitment application built with **Laravel 12/13**, **MySQL 8**, and **Blade templates** — requiring zero React or Node.js.

## Features
1. **5-Step Web Installation Wizard** (`/install`)
   - Step 1: Server & PHP prerequisites check (`PHP >= 8.2`, extensions, writable paths)
   - Step 2: MySQL database connection test, `.env` write, schema migrations, and default RBAC seeding
   - Step 3: Optional Redis configuration with live connection test or skip
   - Step 4: SMTP mail server credentials with test email verification
   - Step 5: Super Admin account provisioning and automatic installer lock
2. **Roles & Permissions (RBAC)**: Granular permission matrix across Dashboard, Roles, Jobs, Applications, and Settings.
3. **HR Dashboard**: Live KPI overview, hiring pipeline funnel, active openings summary, and recent applications.
4. **Jobs Module**: Create/edit job postings, toggle `Active`/`Inactive` status, and track applicant counts per job.
5. **Public Careers Portal & Real-Time Status Tracking**: Candidates apply online, verify mobile numbers via **Firebase Phone Auth OTP** (configured in Admin Settings), and track live application workflow updates by Tracking ID.
6. **Applications Workflow Module**: Full state-machine progression (`Applied` -> `Screening` -> `Interview Scheduled` -> `Technical Assessment` -> `Offer Extended` -> `Hired`, plus `Rejected`/`Withdrawn`) with timestamped audit logs and candidate emails.

## Deployment Instructions
```bash
# 1. Install PHP dependencies
composer install --no-dev --optimize-autoloader

# 2. Copy environment file & generate application key
cp .env.example .env
php artisan key:generate

# 3. Ensure storage & cache permissions
chmod -R 775 storage bootstrap/cache

# 4. Link public storage for candidate resumes
php artisan storage:link

# 5. Serve locally (or configure Nginx / Apache pointing to /public)
php artisan serve
```

Then visit `http://127.0.0.1:8000` — you will be redirected automatically to `/install` to complete the 5-step setup wizard.
