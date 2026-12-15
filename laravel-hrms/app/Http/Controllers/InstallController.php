<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Services\EnvWriterService;
use Database\Seeders\RolesAndPermissionsSeeder;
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
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Throwable;

class InstallController extends Controller
{
    public function __construct(private readonly EnvWriterService $envWriter)
    {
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

        try {
            $useTls = $data['mail_encryption'] === 'ssl';
            $transport = new EsmtpTransport($data['mail_host'], (int) $data['mail_port'], $useTls);
            $transport->setUsername($data['mail_username']);
            $transport->setPassword($data['mail_password']);
            $transport->start();
            $transport->stop();
        } catch (Throwable $e) {
            return back()->withInput()->withErrors([
                'smtp_connection' => 'SMTP handshake failed: ' . $e->getMessage(),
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

        return redirect()->route('install.step5')
            ->with('success', 'SMTP credentials verified and saved.');
    }

    /**
     * Step 5: Create Super Admin Account & Finalize Installation.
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
            'company_name' => ['nullable', 'string', 'max:140'],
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

        if (! empty($data['company_name'])) {
            \App\Models\Setting::setValue('general', 'company_name', $data['company_name']);
        }

        $this->envWriter->update([
            'APP_INSTALLED' => true,
        ]);

        file_put_contents(storage_path('installed'), 'Installed at ' . now()->toIso8601String() . PHP_EOL);
        Artisan::call('config:clear');

        Auth::login($user);

        return redirect()->route('admin.dashboard')
            ->with('success', 'Installation complete. Welcome to Meridian HRMS.');
    }
}
