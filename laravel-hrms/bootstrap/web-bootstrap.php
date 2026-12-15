<?php

/**
 * Zero-CLI Web Dependency Bootstrapper for Meridian HRMS.
 *
 * Triggered automatically by public/index.php ONLY when vendor/autoload.php
 * is not yet present (e.g., immediately after `git pull` on shared hosting).
 * Installs Laravel dependencies directly from the browser via server Composer
 * or in-process composer.phar with zero SSH commands required.
 */

$basePath = dirname(__DIR__);

// Handle AJAX POST request to install vendor/ dependencies from the browser
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && ($_GET['bootstrap_action'] ?? '') === 'install_vendor') {
    header('Content-Type: application/json');
    @set_time_limit(300);
    @ini_set('memory_limit', '1024M');

    if (file_exists($basePath . '/vendor/autoload.php')) {
        echo json_encode(['ok' => true, 'message' => 'Dependencies already installed.']);
        exit;
    }

    $composerHome = $basePath . '/storage/composer-home';
    if (! is_dir($composerHome)) {
        @mkdir($composerHome, 0775, true);
    }

    putenv('COMPOSER_HOME=' . $composerHome);
    putenv('COMPOSER_NO_INTERACTION=1');
    putenv('COMPOSER_ALLOW_SUPERUSER=1');
    putenv('HOME=' . $composerHome);

    $logs = [];

    // Strategy 1: Use pre-installed server Composer binary via proc_open / exec
    $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
    $canExec = function_exists('exec') && ! in_array('exec', $disabled, true);

    if ($canExec) {
        $composerCandidates = [
            '/usr/local/bin/composer',
            '/usr/bin/composer',
            '/opt/cpanel/composer/bin/composer',
            'composer',
        ];
        $phpCandidates = array_filter([
            defined('PHP_BINARY') && PHP_BINARY && ! str_contains(PHP_BINARY, 'fpm') ? PHP_BINARY : null,
            '/usr/bin/php',
            '/usr/local/bin/php',
            'php',
        ]);

        $composerBin = null;
        foreach ($composerCandidates as $cand) {
            if ($cand === 'composer' || (file_exists($cand) && is_readable($cand))) {
                $composerBin = $cand;
                break;
            }
        }

        $phpBin = reset($phpCandidates) ?: 'php';

        if ($composerBin !== null) {
            $cmd = sprintf(
                'cd %s && COMPOSER_HOME=%s COMPOSER_NO_INTERACTION=1 %s %s install --no-dev --optimize-autoloader --no-interaction --no-scripts 2>&1',
                escapeshellarg($basePath),
                escapeshellarg($composerHome),
                escapeshellcmd($phpBin),
                escapeshellarg($composerBin)
            );
            $output = [];
            $exitCode = 1;
            @exec($cmd, $output, $exitCode);
            $logs[] = "CLI Composer exit code: {$exitCode}";
            if (! empty($output)) {
                $logs[] = implode("\n", array_slice($output, -15));
            }
        }
    }

    // Strategy 2: Pure in-process PHP Composer PHAR fallback (works even if exec() is disabled)
    if (! file_exists($basePath . '/vendor/autoload.php')) {
        try {
            $pharPath = $composerHome . '/composer.phar';
            if (! file_exists($pharPath) || filesize($pharPath) < 100000) {
                $pharUrl = 'https://getcomposer.org/composer-stable.phar';
                $pharData = false;

                if (function_exists('curl_init')) {
                    $ch = curl_init($pharUrl);
                    curl_setopt_array($ch, [
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_FOLLOWLOCATION => true,
                        CURLOPT_TIMEOUT => 90,
                        CURLOPT_SSL_VERIFYPEER => true,
                    ]);
                    $pharData = curl_exec($ch);
                    curl_close($ch);
                }
                if ($pharData === false && ini_get('allow_url_fopen')) {
                    $pharData = @file_get_contents($pharUrl);
                }

                if ($pharData === false || strlen($pharData) < 100000) {
                    throw new RuntimeException('Unable to download composer-stable.phar from getcomposer.org.');
                }
                file_put_contents($pharPath, $pharData);
            }

            if ($canExec) {
                $phpBin = (defined('PHP_BINARY') && PHP_BINARY && ! str_contains(PHP_BINARY, 'fpm')) ? PHP_BINARY : 'php';
                $cmd = sprintf(
                    'cd %s && COMPOSER_HOME=%s COMPOSER_NO_INTERACTION=1 %s %s install --no-dev --optimize-autoloader --no-interaction --no-scripts 2>&1',
                    escapeshellarg($basePath),
                    escapeshellarg($composerHome),
                    escapeshellcmd($phpBin),
                    escapeshellarg($pharPath)
                );
                $output = [];
                $exitCode = 1;
                @exec($cmd, $output, $exitCode);
                $logs[] = "PHAR CLI exit code: {$exitCode}";
                if (! empty($output)) {
                    $logs[] = implode("\n", array_slice($output, -15));
                }
            }

            // Pure in-process PHP execution if exec() is disabled on this host
            if (! file_exists($basePath . '/vendor/autoload.php')) {
                chdir($basePath);
                require_once 'phar://' . $pharPath . '/vendor/autoload.php';
                $input = new Symfony\Component\Console\Input\ArrayInput([
                    'command' => 'install',
                    '--no-dev' => true,
                    '--optimize-autoloader' => true,
                    '--no-interaction' => true,
                    '--no-scripts' => true,
                ]);
                $buffer = new Symfony\Component\Console\Output\BufferedOutput();
                $app = new Composer\Console\Application();
                $app->setAutoExit(false);
                $code = $app->run($input, $buffer);
                $logs[] = "In-process Composer exit code: {$code}";
                $logs[] = trim($buffer->fetch());
            }
        } catch (Throwable $e) {
            $logs[] = 'Fallback error: ' . $e->getMessage();
        }
    }

    if (file_exists($basePath . '/vendor/autoload.php')) {
        echo json_encode([
            'ok' => true,
            'message' => 'Laravel framework installed successfully. Redirecting to Step 1...',
        ]);
    } else {
        http_response_code(500);
        echo json_encode([
            'ok' => false,
            'message' => 'Automatic dependency installation did not complete. Check server PHP version (>= 8.2) or memory limit.',
            'details' => implode("\n", $logs),
        ]);
    }
    exit;
}

// Compute live server prerequisite checks for initial browser screen
$phpVersionOk = version_compare(PHP_VERSION, '8.2.0', '>=');
$envReady = file_exists($basePath . '/.env');
$keyReady = $envReady && (bool) preg_match('/^APP_KEY=base64:.+/m', (string) file_get_contents($basePath . '/.env'));
$storageWritable = is_writable($basePath . '/storage') && is_writable($basePath . '/bootstrap/cache');
$requiredExts = ['pdo', 'pdo_mysql', 'mbstring', 'openssl', 'tokenizer', 'xml', 'ctype', 'json', 'bcmath', 'fileinfo'];
$missingExts = array_values(array_filter($requiredExts, fn ($e) => ! extension_loaded($e)));
$readyToBootstrap = $phpVersionOk && $envReady && $keyReady && $storageWritable && count($missingExts) === 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HRMS — Web Setup Installer</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500&family=Plus+Jakarta+Sans:wght@500;600;700&family=Public+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Public Sans', sans-serif; }
        h1, h2, h3, .font-display { font-family: 'Plus Jakarta Sans', sans-serif; }
        .font-mono { font-family: 'JetBrains Mono', monospace; }
    </style>
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen py-10 px-4">
    <div class="max-w-3xl mx-auto">
        <div class="mb-8">
            <h1 class="font-display text-2xl font-bold tracking-tight text-slate-900">HRMS Installation</h1>
            <p class="text-sm text-slate-500 mt-1">Zero-CLI browser setup — environment configuration and application key were generated automatically.</p>
        </div>

        <ol class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-6 gap-2 mb-8">
            <li class="border border-blue-700 bg-white text-slate-900 font-semibold rounded-md px-3 py-2.5 text-xs">
                <div class="font-mono text-[11px]">Step 1</div>
                <div class="truncate mt-0.5">Prerequisites</div>
            </li>
            <li class="border border-slate-200 bg-slate-100/60 text-slate-500 rounded-md px-3 py-2.5 text-xs">
                <div class="font-mono text-[11px]">Step 2</div>
                <div class="truncate mt-0.5">MySQL Database</div>
            </li>
            <li class="border border-slate-200 bg-slate-100/60 text-slate-500 rounded-md px-3 py-2.5 text-xs">
                <div class="font-mono text-[11px]">Step 3</div>
                <div class="truncate mt-0.5">Redis (Optional)</div>
            </li>
            <li class="border border-slate-200 bg-slate-100/60 text-slate-500 rounded-md px-3 py-2.5 text-xs">
                <div class="font-mono text-[11px]">Step 4</div>
                <div class="truncate mt-0.5">SMTP Mail</div>
            </li>
            <li class="border border-slate-200 bg-slate-100/60 text-slate-500 rounded-md px-3 py-2.5 text-xs">
                <div class="font-mono text-[11px]">Step 5</div>
                <div class="truncate mt-0.5">Super Admin</div>
            </li>
            <li class="border border-slate-200 bg-slate-100/60 text-slate-500 rounded-md px-3 py-2.5 text-xs">
                <div class="font-mono text-[11px]">Step 6</div>
                <div class="truncate mt-0.5">Theme &amp; Company</div>
            </li>
        </ol>

        <div class="bg-white border border-slate-200 rounded-lg p-8 space-y-6">
            <div>
                <h2 class="font-display text-xl font-semibold text-slate-900">Step 1: Automatic Environment &amp; Framework Setup</h2>
                <p class="text-sm text-slate-600 mt-1">No SSH or terminal commands needed. Click below to download Laravel packages directly from the browser and continue to MySQL setup.</p>
            </div>

            <div class="border border-slate-200 rounded-md divide-y divide-slate-200 text-sm">
                <div class="px-4 py-3 flex items-center justify-between">
                    <span class="text-slate-700">PHP Version (&gt;= 8.2.0)</span>
                    <span class="font-mono text-xs <?php echo $phpVersionOk ? 'text-emerald-700' : 'text-red-700'; ?>">
                        <?php echo htmlspecialchars(PHP_VERSION); ?> · <?php echo $phpVersionOk ? 'Passed' : 'Upgrade PHP to 8.2+'; ?>
                    </span>
                </div>
                <div class="px-4 py-3 flex items-center justify-between">
                    <span class="text-slate-700">Required PHP Extensions (pdo_mysql, openssl, mbstring, etc.)</span>
                    <span class="text-xs font-medium <?php echo count($missingExts) === 0 ? 'text-emerald-700' : 'text-red-700'; ?>">
                        <?php echo count($missingExts) === 0 ? 'All Installed' : 'Missing: ' . htmlspecialchars(implode(', ', $missingExts)); ?>
                    </span>
                </div>
                <div class="px-4 py-3 flex items-center justify-between">
                    <span class="text-slate-700">Environment File (.env) &amp; Encryption Key (APP_KEY)</span>
                    <span class="text-xs font-medium <?php echo ($envReady && $keyReady) ? 'text-emerald-700' : 'text-red-700'; ?>">
                        <?php echo ($envReady && $keyReady) ? 'Auto-Generated' : 'Not Writable'; ?>
                    </span>
                </div>
                <div class="px-4 py-3 flex items-center justify-between">
                    <span class="text-slate-700">Writable Directories (storage/ &amp; bootstrap/cache/)</span>
                    <span class="text-xs font-medium <?php echo $storageWritable ? 'text-emerald-700' : 'text-red-700'; ?>">
                        <?php echo $storageWritable ? 'Writable' : 'Permission Denied'; ?>
                    </span>
                </div>
            </div>

            <div id="status-box" class="hidden px-4 py-3 border rounded-md text-sm"></div>
            <pre id="error-log" class="hidden p-4 bg-slate-950 text-slate-200 rounded-md text-xs font-mono overflow-auto max-h-48"></pre>

            <div class="flex justify-end pt-2">
                <button
                    id="bootstrap-btn"
                    type="button"
                    <?php echo $readyToBootstrap ? '' : 'disabled'; ?>
                    class="px-5 py-2.5 bg-blue-700 text-white text-sm font-medium rounded-md hover:bg-blue-800 disabled:bg-slate-300 disabled:cursor-not-allowed"
                >
                    Install Laravel Dependencies &amp; Continue
                </button>
            </div>
        </div>
    </div>

    <script>
    (function () {
        const btn = document.getElementById('bootstrap-btn');
        const statusBox = document.getElementById('status-box');
        const errorLog = document.getElementById('error-log');

        btn.addEventListener('click', async function () {
            btn.disabled = true;
            btn.textContent = 'Installing Laravel packages (20–45 seconds)...';
            statusBox.className = 'px-4 py-3 border border-blue-200 bg-blue-50 text-blue-800 rounded-md text-sm';
            statusBox.textContent = 'Downloading Laravel framework and Predis directly on the server. Please keep this tab open...';
            errorLog.classList.add('hidden');

            try {
                const res = await fetch('?bootstrap_action=install_vendor', {
                    method: 'POST',
                    headers: { 'Accept': 'application/json' }
                });
                const data = await res.json();
                if (data.ok) {
                    statusBox.className = 'px-4 py-3 border border-emerald-200 bg-emerald-50 text-emerald-800 rounded-md text-sm';
                    statusBox.textContent = data.message;
                    window.location.href = '/install';
                } else {
                    throw new Error((data.message || 'Bootstrap failed') + (data.details ? '\n' + data.details : ''));
                }
            } catch (err) {
                statusBox.className = 'px-4 py-3 border border-red-200 bg-red-50 text-red-800 rounded-md text-sm';
                statusBox.textContent = 'Automatic setup encountered an error. Details below:';
                errorLog.textContent = err.message || String(err);
                errorLog.classList.remove('hidden');
                btn.disabled = false;
                btn.textContent = 'Retry Laravel Dependency Setup';
            }
        });
    })();
    </script>
</body>
</html>
