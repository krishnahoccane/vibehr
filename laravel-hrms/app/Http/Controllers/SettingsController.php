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

    public function index(): View
    {
        $firebase = Setting::firebasePublicConfig();
        $companyName = Setting::getValue('company_name', config('app.name'));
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

        return view('settings.index', compact('firebase', 'companyName', 'smtp', 'redis'));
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
