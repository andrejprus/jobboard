<?php

use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;

$fixture = getenv('JOBBOARD_E2E_FIXTURE');
if (! $fixture || ! str_starts_with(basename($fixture), 'jobboard-e2e-')) {
    http_response_code(500);
    exit('A generated E2E fixture is required.');
}

$root = dirname(__DIR__, 2);
$public = realpath($fixture.'/public');
if ($public === false) {
    http_response_code(500);
    exit('The E2E fixture assets have not been built.');
}
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = realpath($public.rawurldecode($uri ?: '/'));
if (is_string($file) && is_file($file) && (
    str_starts_with($file, $public.'/build/') || $file === $public.'/favicon.ico'
)) {
    return false;
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->usePublicPath($public);
$app->booted(fn () => app(Vite::class)->useHotFile($fixture.'/unused-vite-hot-file'));
$app->handleRequest(Request::capture());
