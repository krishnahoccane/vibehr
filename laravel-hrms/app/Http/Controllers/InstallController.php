<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Services\EnvWriterService;
use App\Services\SmtpTesterService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use PDO;
use Predis\Client as PredisClient;
use Throwable;

class InstallController extends Controller
{
    public function __construct(
        private readonly EnvWriterService $envWriter,
        private readonly SmtpTesterService $smtpTester
    ) {
    }

    /**
     * Step 1: Server & PHP Pre-requisites Verification.
     */
    public function step1(): View
    {
        $phpVersionOk = version_compare(PHP_VERSION, '8.2.0', '>=');
        $requiredExtensions = ['pdo', 'pdo_mysql', 'mbstring', 'openssl', 'tokenizer', 'xml', 'ctype', 'json', 'bcmath', 'fileinfo'];

        $extensions = [];
        foreach ($requiredExtensions as $ext) {
            $extensions[] = [
                'name' => $ext,
                'loaded' => extension_loaded($ext),
            ];
        }

        $directories = [
            ['path' => 'storage/framework', 'writable' => is_writable(storage_path('framework'))],
            ['path' => 'storage/logs', 'writable' => is_writable(storage_path('logs'))],
            ['path' => 'bootstrap/cache', 'writable' => is_writable(base_path('bootstrap/cache'))],
            ['path' => '.env', 'writable' => file_exists(base_path('.env')) ? is_writable(base_path('.env')) : is_writable(base_path())],
        ];

        $allPassed = $phpVersionOk
            && collect($extensions)->every(fn ($e) => $e['loaded'])
            && collect($directories)->every(fn ($d) => $d['writable']);

        return view('install.step1-prerequisites', compact('phpVersionOk', 'extensions', 'directories', 'allPassed'));
    }

    /**
     * Step 2: MySQL Database Connection Form.
     */
    public function step2(): View
    {
        return view('install.step2-database');
    }

    /**
     * Step 2 Action: Verify MySQL connection, persist .env, run migrations & RBAC seeder.
     */
    public function saveDatabase(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'db_host' => ['required', 'string', 'max:120'],
            'db_port' => ['required', 'integer', 'between:1,65535'],
            'db_database' => ['required', 'string', 'max:120'],
            'db_username' => ['required', 'string', 'max:120'],
            'db_password' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $dsn = sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                $data['db_host'],
                $data['db_port'],
                $data['db_database']
            );
            $pdo = new PDO($dsn, $data['db_username'], (string) ($data['db_password'] ?? ''), [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 5,
            ]);
            $pdo->query('SELECT 1');
        } catch (Throwable $e) {
            return back()->withInput()->withErrors([
                'db_connection' => 'MySQL connection failed: ' . $e->getMessage(),
            ]);
        }

        $this->envWriter->update([
            'DB_CONNECTION' => 'mysql',
            'DB_HOST' => $data['db_host'],
            'DB_PORT' => $data['db_port'],
            'DB_DATABASE' => $data['db_database'],
            'DB_USERNAME' => $data['db_username'],
            'DB_PASSWORD' => $data['db_password'] ?? '',
        ]);

        Config::set('database.default', 'mysql');
        Config::set('database.connections.mysql.host', $data['db_host']);
        Config::set('database.connections.mysql.port', $data['db_port']);
        Config::set('database.connections.mysql.database', $data['db_database']);
        Config::set('database.connections.mysql.username', $data['db_username']);
        Config::set('database.connections.mysql.password', $data['db_password'] ?? '');
        DB::purge('mysql');

        Artisan::call('migrate', ['--force' => true]);
        Artisan::call('db:seed', ['--class' => RolesAndPermissionsSeeder::class, '--force' => true]);

        return redirect()->route('install.step3')
            ->with('success', 'MySQL connected, migrations applied, and default roles seeded.');
    }

    /**
     * Step 3: Optional Redis Cache / Session Setup.
     */
    public function step3(): View
    {
        return view('install.step3-redis');
    }

    public function saveRedis(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'redis_host' => ['required', 'string', 'max:120'],
            'redis_port' => ['required', 'integer', 'between:1,65535'],
            'redis_password' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $client = new PredisClient([
                'scheme' => 'tcp',
                'host' => $data['redis_host'],
                'port' => (int) $data['redis_port'],
                'password' => $data['redis_password'] ?: null,
                'timeout' => 3.0,
            ]);
            $client->ping();
        } catch (Throwable $e) {
            return back()->withInput()->withErrors([
                'redis_connection' => 'Redis connection failed: ' . $e->getMessage(),
            ]);
        }

        $this->envWriter->update([
            'REDIS_ENABLED' => true,
            'REDIS_HOST' => $data['redis_host'],
            'REDIS_PORT' => $data['redis_port'],
            'REDIS_PASSWORD' => $data['redis_password'] ?: null,
            'CACHE_STORE' => 'redis',
            'SESSION_DRIVER' => 'redis',
        ]);

        return redirect()->route('install.step4')
            ->with('success', 'Redis connected and enabled for cache and sessions.');
    }

    public function skipRedis(): RedirectResponse
    {
        $this->envWriter->update([
            'REDIS_ENABLED' => false,
            'CACHE_STORE' => 'database',
            'SESSION_DRIVER' => 'database',
        ]);

        return redirect()->route('install.step4')
            ->with('info', 'Redis skipped. Using MySQL database driver for sessions and cache.');
    }

    /**
     * Step 4: SMTP Credentials Configuration.
     */
    public function step4(): View
    {
        return view('install.step4-smtp');
    }

    public function testSmtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'mail_host' => ['required', 'string', 'max:160'],
            'mail_port' => ['required', 'integer', 'between:1,65535'],
            'mail_username' => ['required', 'string', 'max:160'],
            'mail_password' => ['required', 'string', 'max:255'],
            'mail_encryption' => ['required', 'in:tls,ssl,none'],
            'mail_from_address' => ['required', 'email', 'max:160'],
            'mail_from_name' => ['required', 'string', 'max:120'],
            'test_email' => ['required', 'email', 'max:160'],
        ]);

        try {
            $this->smtpTester->sendTestEmail($data, $data['test_email'], $data['mail_from_name'] ?: 'Company HRMS');
            $signature = $this->smtpTester->signature($data);
            $request->session()->put('install_smtp_verified_signature', $signature);

            return response()->json([
                'ok' => true,
                'message' => 'Test email sent successfully to ' . $data['test_email'] . '. You can now save these SMTP credentials.',
            ]);
        } catch (Throwable $e) {
            $request->session()->forget('install_smtp_verified_signature');

            return response()->json([
                'ok' => false,
                'message' => 'SMTP test email failed: ' . $e->getMessage(),
            ], 422);
        }
    }

    public function saveSmtp(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'mail_host' => ['required', 'string', 'max:160'],
            'mail_port' => ['required', 'integer', 'between:1,65535'],
            'mail_username' => ['required', 'string', 'max:160'],
            'mail_password' => ['required', 'string', 'max:255'],
            'mail_encryption' => ['required', 'in:tls,ssl,none'],
            'mail_from_address' => ['required', 'email', 'max:160'],
            'mail_from_name' => ['required', 'string', 'max:120'],
        ]);

        $expectedSig = $this->smtpTester->signature($data);
        $verifiedSig = (string) $request->session()->get('install_smtp_verified_signature', '');

        if (! hash_equals($expectedSig, $verifiedSig)) {
            return back()->withInput()->withErrors([
                'smtp_connection' => 'Please send a successful test email with these exact SMTP credentials before saving.',
            ]);
        }

        $this->envWriter->update([
            'MAIL_MAILER' => 'smtp',
            'MAIL_HOST' => $data['mail_host'],
            'MAIL_PORT' => $data['mail_port'],
            'MAIL_USERNAME' => $data['mail_username'],
            'MAIL_PASSWORD' => $data['mail_password'],
            'MAIL_ENCRYPTION' => $data['mail_encryption'] === 'none' ? null : $data['mail_encryption'],
            'MAIL_FROM_ADDRESS' => $data['mail_from_address'],
            'MAIL_FROM_NAME' => $data['mail_from_name'],
        ]);

        $request->session()->forget('install_smtp_verified_signature');

        return redirect()->route('install.step5')
            ->with('success', 'SMTP test email verified and credentials saved.');
    }

    /**
     * Step 5: Create Super Admin Account (Company Info moved to Step 6).
     */
    public function step5(): View
    {
        return view('install.step5-admin');
    }

    public function createSuperAdmin(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:160', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $superAdminRole = Role::where('slug', 'super-admin')->firstOrFail();

        $user = User::create([
            'role_id' => $superAdminRole->id,
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'department' => 'Executive / HR Administration',
            'is_active' => true,
        ]);

        Auth::login($user);

        return redirect()->route('install.step6')
            ->with('success', 'Super Admin account created. Now personalize your theme, login page, menu style, and company details.');
    }

    /**
     * Step 6: Theme, Login Page Style, Menu Style & Company Information.
     */
    public function step6(): View
    {
        $themes = \App\Models\Setting::availableThemes();
        $loginStyles = \App\Models\Setting::availableLoginStyles();
        $menuStyles = \App\Models\Setting::availableMenuStyles();

        return view('install.step6-appearance', compact('themes', 'loginStyles', 'menuStyles'));
    }

    public function saveAppearance(Request $request): RedirectResponse
    {
        $themeKeys = array_keys(\App\Models\Setting::availableThemes());
        $loginKeys = array_keys(\App\Models\Setting::availableLoginStyles());
        $menuKeys = array_keys(\App\Models\Setting::availableMenuStyles());

        $data = $request->validate([
            'ui_theme' => ['required', 'in:' . implode(',', $themeKeys)],
            'login_style' => ['required', 'in:' . implode(',', $loginKeys)],
            'menu_style' => ['required', 'in:' . implode(',', $menuKeys)],
            'company_name' => ['required', 'string', 'max:140'],
            'company_tagline' => ['nullable', 'string', 'max:200'],
            'company_email' => ['nullable', 'email', 'max:160'],
            'company_phone' => ['nullable', 'string', 'max:40'],
            'company_website' => ['nullable', 'url', 'max:200'],
            'company_address' => ['nullable', 'string', 'max:240'],
            'company_logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,svg,webp', 'max:2048'],
        ]);

        \App\Models\Setting::setValue('appearance', 'ui_theme', $data['ui_theme']);
        \App\Models\Setting::setValue('appearance', 'login_style', $data['login_style']);
        \App\Models\Setting::setValue('appearance', 'menu_style', $data['menu_style']);

        \App\Models\Setting::setValue('company', 'company_name', $data['company_name']);
        \App\Models\Setting::setValue('company', 'company_tagline', $data['company_tagline'] ?? '');
        \App\Models\Setting::setValue('company', 'company_email', $data['company_email'] ?? '');
        \App\Models\Setting::setValue('company', 'company_phone', $data['company_phone'] ?? '');
        \App\Models\Setting::setValue('company', 'company_website', $data['company_website'] ?? '');
        \App\Models\Setting::setValue('company', 'company_address', $data['company_address'] ?? '');

        if ($request->hasFile('company_logo')) {
            $logoPath = $request->file('company_logo')->store('branding', 'public');
            \App\Models\Setting::setValue('company', 'company_logo', $logoPath);
        }

        $this->envWriter->update([
            'APP_NAME' => $data['company_name'],
            'APP_INSTALLED' => true,
        ]);

        file_put_contents(storage_path('installed'), 'Installed at ' . now()->toIso8601String() . PHP_EOL);
        Artisan::call('config:clear');

        return redirect()->route('admin.dashboard')
            ->with('success', 'Installation complete! Welcome to ' . $data['company_name'] . '.');
    }
}
