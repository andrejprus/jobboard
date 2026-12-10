<?php

use Illuminate\Foundation\Application;
use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// DirectAdmin publishes public_html beside the private application directory.
$root = dirname(__DIR__);
if (is_file(__DIR__.'/bootstrap/app.php') && is_file(__DIR__.'/vendor/autoload.php')) {
    $root = __DIR__;
} elseif (basename(__DIR__) === 'public_html') {
    $root .= '/jobboard';
}

// Determine if the application is in maintenance mode...
if (file_exists($maintenance = $root.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

if (! is_file($root.'/vendor/autoload.php') || ! is_file($root.'/bootstrap/app.php')) {
    http_response_code(503);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Vary: Accept-Language');

    $preferred = class_exists(Locale::class, false)
        ? Locale::getPrimaryLanguage(Locale::acceptFromHttp($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '') ?: '')
        : '';
    $locale = is_string($preferred) && preg_match('/\A[a-z]{2}\z/', $preferred)
        && is_file($root."/lang/{$preferred}/api_errors.php") ? $preferred : 'en';
    $catalog = $root."/lang/{$locale}/api_errors.php";
    if (is_file($catalog)) {
        header('Content-Language: '.$locale);
        $messages = require $catalog;
        exit($messages['service_unavailable']);
    }

    exit;
}

// Register the Composer autoloader...
require $root.'/vendor/autoload.php';

// Bootstrap Laravel and handle the request...
/** @var Application $app */
$app = require_once $root.'/bootstrap/app.php';

$app->handleRequest(Request::capture());
