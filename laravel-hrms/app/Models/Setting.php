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
}
