<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// 1. Auto-create storage folders, .env, APP_KEY, APP_URL, and storage symlink (Zero-CLI)
require __DIR__.'/../bootstrap/auto-env.php';

// 2. If vendor/ is not present yet (fresh git pull), run the in-browser dependency bootstrapper
if (! file_exists(__DIR__.'/../vendor/autoload.php')) {
    require __DIR__.'/../bootstrap/web-bootstrap.php';
    exit;
}

if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

require __DIR__.'/../vendor/autoload.php';

/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

$app->handleRequest(Request::capture());
