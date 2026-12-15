<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class FirebaseOtpService
{
    /**
     * Verifies a Firebase Phone Auth ID Token server-side using Firebase Identity Toolkit
     * and validates that the verified phone number matches the submitted mobile number.
     *
     * @return array{uid: string, phone_number: string}
     */
    public function verifyIdToken(string $idToken, string $expectedPhone): array
    {
        $apiKey = (string) Setting::getValue('firebase_api_key', '');
        if ($apiKey === '') {
            throw new RuntimeException('Firebase API Key is not configured in Admin Settings.');
        }

        $response = Http::timeout(10)->post(
            'https://identitytoolkit.googleapis.com/v1/accounts:lookup?key=' . urlencode($apiKey),
            ['idToken' => $idToken]
        );

        if (! $response->successful()) {
            throw new RuntimeException('Firebase OTP verification failed or token has expired.');
        }

        $user = $response->json('users.0');
        if (! is_array($user) || empty($user['phoneNumber']) || empty($user['localId'])) {
            throw new RuntimeException('Verified phone number not found in Firebase token.');
        }

        $normalizedVerified = $this->normalizePhone((string) $user['phoneNumber']);
        $normalizedExpected = $this->normalizePhone($expectedPhone);

        if ($normalizedVerified !== $normalizedExpected) {
            throw new RuntimeException('Submitted mobile number does not match the OTP-verified phone number.');
        }

        return [
            'uid' => (string) $user['localId'],
            'phone_number' => (string) $user['phoneNumber'],
        ];
    }

    public function normalizePhone(string $phone): string
    {
        return preg_replace('/[^\d+]/', '', trim($phone)) ?? '';
    }
}
