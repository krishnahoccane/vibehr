<?php

/**
 * Zero-CLI Auto-Bootstrapper for Meridian HRMS.
 *
 * Runs automatically on every request before Laravel boots:
 * 1. Creates required writable storage & cache directories.
 * 2. Copies .env.example -> .env if missing.
 * 3. Auto-generates a cryptographically secure 256-bit APP_KEY if empty.
 * 4. Auto-detects APP_URL from the connected domain.
 * 5. Ensures public/storage symlink if supported.
 */

$basePath = dirname(__DIR__);

// 1. Ensure writable Laravel storage & cache directories exist
$requiredDirs = [
    $basePath . '/storage/app/public',
    $basePath . '/storage/app/private',
    $basePath . '/storage/framework/cache/data',
    $basePath . '/storage/framework/sessions',
    $basePath . '/storage/framework/views',
    $basePath . '/storage/logs',
    $basePath . '/bootstrap/cache',
];

foreach ($requiredDirs as $dir) {
    if (! is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
}

// 2. Auto-create .env from .env.example if missing
$envFile = $basePath . '/.env';
$envExample = $basePath . '/.env.example';

if (! file_exists($envFile) && file_exists($envExample)) {
    @copy($envExample, $envFile);
}

// 3. Auto-generate APP_KEY and detect APP_URL if not yet configured
if (file_exists($envFile) && is_writable($envFile)) {
    $envContent = (string) file_get_contents($envFile);
    $modified = false;

    // Generate APP_KEY automatically (replaces `php artisan key:generate`)
    if (preg_match('/^APP_KEY=\s*$/m', $envContent)) {
        $generatedKey = 'base64:' . base64_encode(random_bytes(32));
        $envContent = (string) preg_replace('/^APP_KEY=\s*$/m', 'APP_KEY=' . $generatedKey, $envContent, 1);
        $modified = true;
    } elseif (! preg_match('/^APP_KEY=/m', $envContent)) {
        $generatedKey = 'base64:' . base64_encode(random_bytes(32));
        $envContent = "APP_KEY={$generatedKey}\n" . $envContent;
        $modified = true;
    }

    // Auto-detect connected domain for APP_URL on first visit
    if (! empty($_SERVER['HTTP_HOST']) && preg_match('/^APP_URL=http:\/\/localhost(:8000)?\s*$/m', $envContent)) {
        $isHttps = (! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
            || (($_SERVER['SERVER_PORT'] ?? '') == '443');
        $scheme = $isHttps ? 'https' : 'http';
        $detectedUrl = $scheme . '://' . preg_replace('/[^a-zA-Z0-9.\-:]/', '', (string) $_SERVER['HTTP_HOST']);
        $envContent = (string) preg_replace('/^APP_URL=.*$/m', 'APP_URL=' . $detectedUrl, $envContent, 1);
        $modified = true;
    }

    if ($modified) {
        @file_put_contents($envFile, $envContent, LOCK_EX);
    }
}

// 4. Auto-create public/storage symlink if absent (non-fatal on shared hosting)
$publicStorageLink = $basePath . '/public/storage';
$storagePublicTarget = $basePath . '/storage/app/public';
if (! file_exists($publicStorageLink) && function_exists('symlink') && is_dir($storagePublicTarget)) {
    @symlink($storagePublicTarget, $publicStorageLink);
}
