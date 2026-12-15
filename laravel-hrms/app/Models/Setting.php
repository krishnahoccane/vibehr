<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class Setting extends Model
{
    protected $fillable = [
        'group',
        'key',
        'value',
        'is_encrypted',
    ];

    protected function casts(): array
    {
        return [
            'is_encrypted' => 'boolean',
        ];
    }

    public static function getValue(string $key, ?string $default = null): ?string
    {
        $record = static::where('key', $key)->first();
        if (! $record || $record->value === null) {
            return $default;
        }

        return $record->is_encrypted ? Crypt::decryptString($record->value) : $record->value;
    }

    public static function setValue(string $group, string $key, ?string $value, bool $encrypt = false): void
    {
        $stored = ($encrypt && $value !== null && $value !== '')
            ? Crypt::encryptString($value)
            : $value;

        static::updateOrCreate(
            ['key' => $key],
            [
                'group' => $group,
                'value' => $stored,
                'is_encrypted' => $encrypt,
            ]
        );
    }

    /**
     * Public Firebase client config used on the candidate application form for OTP verification.
     *
     * @return array<string, mixed>
     */
    public static function firebasePublicConfig(): array
    {
        return [
            'enabled' => static::getValue('firebase_otp_enabled', '1') === '1',
            'apiKey' => (string) static::getValue('firebase_api_key', ''),
            'authDomain' => (string) static::getValue('firebase_auth_domain', ''),
            'projectId' => (string) static::getValue('firebase_project_id', ''),
            'storageBucket' => (string) static::getValue('firebase_storage_bucket', ''),
            'messagingSenderId' => (string) static::getValue('firebase_messaging_sender_id', ''),
            'appId' => (string) static::getValue('firebase_app_id', ''),
        ];
    }

    /**
     * Appearance, theme, menu style, login layout, and company details shared across Blade views.
     *
     * @return array<string, mixed>
     */
    public static function brandingConfig(): array
    {
        try {
            $themeKey = (string) static::getValue('ui_theme', 'slate-cobalt');
            $themes = static::availableThemes();
            $theme = $themes[$themeKey] ?? $themes['slate-cobalt'];

            $storedCompanyName = trim((string) static::getValue('company_name', ''));
            $companyName = $storedCompanyName !== '' ? $storedCompanyName : (string) config('app.name', 'Company HRMS');
            $logoPath = trim((string) static::getValue('company_logo', ''));
            $logoUrl = '';

            if ($logoPath !== '' && \Illuminate\Support\Facades\Storage::disk('public')->exists($logoPath)) {
                $logoUrl = route('brand.logo', ['v' => substr(md5($logoPath), 0, 10)]);
            }

            return [
                'company_name' => $companyName,
                'company_tagline' => (string) static::getValue('company_tagline', 'Modern People Operations & Talent Acquisition'),
                'company_email' => (string) static::getValue('company_email', ''),
                'company_phone' => (string) static::getValue('company_phone', ''),
                'company_website' => (string) static::getValue('company_website', ''),
                'company_address' => (string) static::getValue('company_address', ''),
                'company_logo' => $logoPath,
                'company_logo_url' => $logoUrl,
                'ui_theme' => $themeKey,
                'theme' => $theme,
                'login_style' => (string) static::getValue('login_style', 'split-brand'),
                'menu_style' => (string) static::getValue('menu_style', 'sidebar-light'),
            ];
        } catch (\Throwable) {
            $themes = static::availableThemes();
            return [
                'company_name' => (string) config('app.name', 'Company HRMS'),
                'company_tagline' => 'Modern People Operations & Talent Acquisition',
                'company_email' => '',
                'company_phone' => '',
                'company_website' => '',
                'company_address' => '',
                'company_logo' => '',
                'company_logo_url' => '',
                'ui_theme' => 'slate-cobalt',
                'theme' => $themes['slate-cobalt'],
                'login_style' => 'split-brand',
                'menu_style' => 'sidebar-light',
            ];
        }
    }

    /**
     * @return array<string, array<string, string>>
     */
    public static function availableThemes(): array
    {
        return [
            'slate-cobalt' => [
                'name' => 'Slate & Cobalt',
                'description' => 'Crisp neutral workspace with enterprise cobalt primary actions.',
                'accent_hex' => '#1d4ed8',
                'accent_bg' => 'bg-blue-700 hover:bg-blue-800',
                'accent_text' => 'text-blue-700',
                'accent_soft' => 'bg-blue-50 text-blue-900 border-blue-700',
                'canvas_bg' => 'bg-slate-50',
                'panel_dark' => 'bg-slate-900',
            ],
            'obsidian-indigo' => [
                'name' => 'Obsidian Indigo',
                'description' => 'Deep executive indigo contrast with clean high-legibility panels.',
                'accent_hex' => '#4338ca',
                'accent_bg' => 'bg-indigo-700 hover:bg-indigo-800',
                'accent_text' => 'text-indigo-700',
                'accent_soft' => 'bg-indigo-50 text-indigo-900 border-indigo-700',
                'canvas_bg' => 'bg-slate-50',
                'panel_dark' => 'bg-indigo-950',
            ],
            'emerald-civic' => [
                'name' => 'Forest Emerald',
                'description' => 'Calm institutional green paired with balanced cool gray surfaces.',
                'accent_hex' => '#047857',
                'accent_bg' => 'bg-emerald-700 hover:bg-emerald-800',
                'accent_text' => 'text-emerald-700',
                'accent_soft' => 'bg-emerald-50 text-emerald-900 border-emerald-700',
                'canvas_bg' => 'bg-stone-50',
                'panel_dark' => 'bg-emerald-950',
            ],
            'graphite-amber' => [
                'name' => 'Graphite & Amber',
                'description' => 'Warm architectural charcoal accents with understated amber highlights.',
                'accent_hex' => '#b45309',
                'accent_bg' => 'bg-amber-700 hover:bg-amber-800',
                'accent_text' => 'text-amber-700',
                'accent_soft' => 'bg-amber-50 text-amber-900 border-amber-700',
                'canvas_bg' => 'bg-zinc-50',
                'panel_dark' => 'bg-zinc-900',
            ],
            'nordic-teal' => [
                'name' => 'Nordic Teal',
                'description' => 'Refined coastal teal primary controls over crisp neutral surfaces.',
                'accent_hex' => '#0f766e',
                'accent_bg' => 'bg-teal-700 hover:bg-teal-800',
                'accent_text' => 'text-teal-700',
                'accent_soft' => 'bg-teal-50 text-teal-900 border-teal-700',
                'canvas_bg' => 'bg-slate-50',
                'panel_dark' => 'bg-teal-950',
            ],
        ];
    }

    /**
     * @return array<string, array<string, string>>
     */
    public static function availableLoginStyles(): array
    {
        return [
            'centered-card' => [
                'name' => 'Centered Minimal Card',
                'description' => 'Focused single-column login panel centered on a clean neutral canvas.',
            ],
            'split-brand' => [
                'name' => 'Split Brand Showcase',
                'description' => '50/50 split with company identity panel on the left and sign-in form on the right.',
            ],
            'editorial-sidebar' => [
                'name' => 'Left Form & Visual Stage',
                'description' => 'Anchored full-height white form column paired with a themed architectural backdrop.',
            ],
            'elevated-banner' => [
                'name' => 'Top Header Banner',
                'description' => 'Full-width themed brand banner framing an elevated sign-in box below.',
            ],
        ];
    }

    /**
     * @return array<string, array<string, string>>
     */
    public static function availableMenuStyles(): array
    {
        return [
            'sidebar-light' => [
                'name' => 'Light Expanded Sidebar',
                'description' => 'Classic 256px white left sidebar with subtle hairline borders.',
            ],
            'sidebar-dark' => [
                'name' => 'Dark Contrast Sidebar',
                'description' => 'Deep themed left sidebar paired with a bright workspace canvas.',
            ],
            'sidebar-compact' => [
                'name' => 'Compact Rail Navigation',
                'description' => 'Slim left navigation rail maximizing screen width for wide HR tables.',
            ],
            'top-horizontal' => [
                'name' => 'Horizontal Top Bar',
                'description' => 'Single-row top navigation bar with full-width content layout.',
            ],
        ];
    }
}
