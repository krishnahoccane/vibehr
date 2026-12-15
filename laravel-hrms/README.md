# Meridian HRMS (Laravel 12/13 + MySQL)

A complete Human Resource Management & Recruitment application built with **Laravel 12/13**, **MySQL 8**, and **Blade templates** — requiring zero React or Node.js.

## Features
1. **6-Step Web Installation Wizard** (`/install`)
   - Step 1: Server & PHP prerequisites check (`PHP >= 8.2`, extensions, writable paths)
   - Step 2: MySQL database connection test, `.env` write, schema migrations, and default RBAC seeding
   - Step 3: Optional Redis configuration with live connection test or skip
   - Step 4: SMTP mail server credentials with connection verification
   - Step 5: Super Admin account provisioning
   - Step 6: Theme selection (5 palettes), Login Page Style (4 layouts), Menu Style (4 layouts), Company Information & automatic installer lock
2. **Roles & Permissions (RBAC)**: Granular permission matrix across Dashboard, Roles, Jobs, Applications, and Settings.
3. **HR Dashboard**: Live KPI overview, hiring pipeline funnel, active openings summary, and recent applications.
4. **Jobs Module**: Create/edit job postings, toggle `Active`/`Inactive` status, and track applicant counts per job.
5. **Public Careers Portal & Real-Time Status Tracking**: Candidates apply online, verify mobile numbers via **Firebase Phone Auth OTP** (configured in Admin Settings), and track live application workflow updates by Tracking ID.
6. **Applications Workflow Module**: Full state-machine progression (`Applied` -> `Screening` -> `Interview Scheduled` -> `Technical Assessment` -> `Offer Extended` -> `Hired`, plus `Rejected`/`Withdrawn`) with timestamped audit logs and candidate emails.

## Zero-CLI Deployment (Git Pull -> Open `/install`)

No SSH commands (`composer install`, `cp .env.example .env`, or `php artisan key:generate`) are required:

1. Push this directory to your Git repository and pull it into your domain's web root (for example, `public_html` on Hostinger or cPanel).
2. Open **`https://your-domain.com/install`** in your browser.
3. On first visit, Meridian HRMS automatically:
   - Creates writable `storage/` and `bootstrap/cache/` directories
   - Copies `.env.example` to `.env`, generates a 256-bit `APP_KEY`, and sets `APP_URL` to your connected domain
   - Installs Laravel & Predis dependencies directly from the browser (one click, no SSH required)
4. Complete the 6-step guided setup wizard in your browser (Prerequisites -> MySQL -> Optional Redis -> SMTP -> Super Admin -> Theme, Login Style, Menu Style & Company Info).
