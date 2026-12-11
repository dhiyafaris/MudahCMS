<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = __DIR__.'/../storage/framework/maintenance.php')) {
    require $maintenance;
}

// Register the Composer autoloader...
require __DIR__.'/../vendor/autoload.php';

// Self-heal stale bootstrap/cache manifests (e.g. after cPanel ZIP upgrades removing dev packages)
$servicesCache = __DIR__.'/../bootstrap/cache/services.php';
if (is_file($servicesCache)) {
    $cachedServices = @include $servicesCache;
    if (is_array($cachedServices) && is_array($cachedServices['providers'] ?? null)) {
        foreach ($cachedServices['providers'] as $providerClass) {
            if (is_string($providerClass) && ! class_exists($providerClass)) {
                @unlink($servicesCache);
                @unlink(__DIR__.'/../bootstrap/cache/packages.php');
                break;
            }
        }
    }
}

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once __DIR__.'/../bootstrap/app.php';

// Support single-folder shared cPanel hosting at BOTH root (/) and subfolders (/web, /cms, etc.)
if (isset($_SERVER['SCRIPT_NAME']) && preg_match('#^(.*)/public/index\.php$#', $_SERVER['SCRIPT_NAME'], $m)) {
    $basePrefix = $m[1];
    $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
    $publicPrefix = $basePrefix.'/public';

    if (! str_starts_with($requestUri, $publicPrefix.'/') && $requestUri !== $publicPrefix) {
        $_SERVER['SCRIPT_NAME'] = $basePrefix.'/index.php';
        if (isset($_SERVER['PHP_SELF'])) {
            $_SERVER['PHP_SELF'] = $basePrefix.'/index.php';
        }

        // Ensure exact subfolder hit without trailing slash (e.g. /web or /web?foo=1) keeps baseUrl=/web
        if ($basePrefix !== '') {
            if ($requestUri === $basePrefix) {
                $_SERVER['REQUEST_URI'] = $basePrefix.'/';
            } elseif (str_starts_with($requestUri, $basePrefix.'?')) {
                $_SERVER['REQUEST_URI'] = $basePrefix.'/?'.substr($requestUri, strlen($basePrefix) + 1);
            }
        }
    }
}

$app->handleRequest(Request::capture());
