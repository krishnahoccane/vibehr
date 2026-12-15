<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\EnvWriterService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function __construct(private readonly EnvWriterService $envWriter)
    {
    }

    public function index(Request $request): View
    {
        $defaultTab = $request->user()?->isSuperAdmin() ? 'appearance' : 'firebase';
        $activeTab = (string) $request->query('tab', $defaultTab);

        if ($activeTab === 'appearance' && ! $request->user()?->isSuperAdmin()) {
            $activeTab = 'firebase';
        }

        return $this->renderSettingsView($activeTab);
    }

    public function appearance(Request $request): View
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Only Super Admins can manage appearance settings.');

        return $this->renderSettingsView('appearance');
    }

    private function renderSettingsView(string $activeTab): View
    {
        $firebase = Setting::firebasePublicConfig();
        $companyName = Setting::getValue('company_name', config('app.name', 'Company HRMS'));
        $smtp = [
            'host' => env('MAIL_HOST', ''),
            'port' => env('MAIL_PORT', 587),
            'username' => env('MAIL_USERNAME', ''),
            'encryption' => env('MAIL_ENCRYPTION', 'tls'),
            'from_address' => env('MAIL_FROM_ADDRESS', ''),
        ];
        $redis = [
            'enabled' => filter_var(env('REDIS_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
            'host' => env('REDIS_HOST', '127.0.0.1'),
            'port' => env('REDIS_PORT', 6379),
        ];
        $themes = Setting::availableThemes();
        $loginStyles = Setting::availableLoginStyles();
        $menuStyles = Setting::availableMenuStyles();

        return view('settings.index', compact(
            'activeTab',
            'firebase',
            'companyName',
            'smtp',
            'redis',
            'themes',
            'loginStyles',
            'menuStyles'
        ));
    }

    public function updateAppearance(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403, 'Only Super Admins can update theme, login style, and menu style.');

        $themeKeys = array_keys(Setting::availableThemes());
        $loginKeys = array_keys(Setting::availableLoginStyles());
        $menuKeys = array_keys(Setting::availableMenuStyles());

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
            'company_logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,svg,webp', 'max:2048'],
        ]);

        Setting::setValue('appearance', 'ui_theme', $data['ui_theme']);
        Setting::setValue('appearance', 'login_style', $data['login_style']);
        Setting::setValue('appearance', 'menu_style', $data['menu_style']);
        Setting::setValue('company', 'company_name', $data['company_name']);
        Setting::setValue('company', 'company_tagline', $data['company_tagline'] ?? '');
        Setting::setValue('company', 'company_email', $data['company_email'] ?? '');
        Setting::setValue('company', 'company_phone', $data['company_phone'] ?? '');
        Setting::setValue('company', 'company_website', $data['company_website'] ?? '');
        Setting::setValue('company', 'company_address', $data['company_address'] ?? '');

        if ($request->hasFile('company_logo')) {
            $logoPath = $request->file('company_logo')->store('branding', 'public');
            Setting::setValue('company', 'company_logo', $logoPath);
        }

        $this->envWriter->update([
            'APP_NAME' => $data['company_name'],
        ]);

        return redirect()->route('admin.settings.appearance.edit')
            ->with('success', 'Appearance (theme, menu style, login style) and company profile updated.');
    }

    /**
     * Save Firebase Web SDK details used for candidate Mobile OTP verification.
     */
    public function updateFirebase(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'firebase_otp_enabled' => ['nullable', 'boolean'],
            'firebase_api_key' => ['required_if:firebase_otp_enabled,1', 'nullable', 'string', 'max:255'],
            'firebase_auth_domain' => ['required_if:firebase_otp_enabled,1', 'nullable', 'string', 'max:255'],
            'firebase_project_id' => ['required_if:firebase_otp_enabled,1', 'nullable', 'string', 'max:255'],
            'firebase_storage_bucket' => ['nullable', 'string', 'max:255'],
            'firebase_messaging_sender_id' => ['nullable', 'string', 'max:255'],
            'firebase_app_id' => ['required_if:firebase_otp_enabled,1', 'nullable', 'string', 'max:255'],
        ]);

        Setting::setValue('firebase', 'firebase_otp_enabled', $request->boolean('firebase_otp_enabled') ? '1' : '0');
        Setting::setValue('firebase', 'firebase_api_key', $data['firebase_api_key'] ?? '');
        Setting::setValue('firebase', 'firebase_auth_domain', $data['firebase_auth_domain'] ?? '');
        Setting::setValue('firebase', 'firebase_project_id', $data['firebase_project_id'] ?? '');
        Setting::setValue('firebase', 'firebase_storage_bucket', $data['firebase_storage_bucket'] ?? '');
        Setting::setValue('firebase', 'firebase_messaging_sender_id', $data['firebase_messaging_sender_id'] ?? '');
        Setting::setValue('firebase', 'firebase_app_id', $data['firebase_app_id'] ?? '');

        return back()->with('success', 'Firebase Mobile OTP configuration saved.');
    }

    public function updateSmtp(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'mail_host' => ['required', 'string', 'max:160'],
            'mail_port' => ['required', 'integer', 'between:1,65535'],
            'mail_username' => ['required', 'string', 'max:160'],
            'mail_password' => ['nullable', 'string', 'max:255'],
            'mail_encryption' => ['required', 'in:tls,ssl,none'],
            'mail_from_address' => ['required', 'email'],
        ]);

        $payload = [
            'MAIL_HOST' => $data['mail_host'],
            'MAIL_PORT' => $data['mail_port'],
            'MAIL_USERNAME' => $data['mail_username'],
            'MAIL_ENCRYPTION' => $data['mail_encryption'] === 'none' ? null : $data['mail_encryption'],
            'MAIL_FROM_ADDRESS' => $data['mail_from_address'],
        ];

        if (! empty($data['mail_password'])) {
            $payload['MAIL_PASSWORD'] = $data['mail_password'];
        }

        $this->envWriter->update($payload);

        return back()->with('success', 'SMTP configuration updated.');
    }

    public function updateRedis(Request $request): RedirectResponse
    {
        $enabled = $request->boolean('redis_enabled');
        $data = $request->validate([
            'redis_host' => ['required_if:redis_enabled,1', 'nullable', 'string'],
            'redis_port' => ['required_if:redis_enabled,1', 'nullable', 'integer'],
            'redis_password' => ['nullable', 'string'],
        ]);

        $this->envWriter->update([
            'REDIS_ENABLED' => $enabled,
            'REDIS_HOST' => $data['redis_host'] ?? '127.0.0.1',
            'REDIS_PORT' => $data['redis_port'] ?? 6379,
            'REDIS_PASSWORD' => $data['redis_password'] ?: null,
            'CACHE_STORE' => $enabled ? 'redis' : 'database',
            'SESSION_DRIVER' => $enabled ? 'redis' : 'database',
        ]);

        return back()->with('success', $enabled ? 'Redis enabled.' : 'Redis disabled; reverted to database driver.');
    }
}
