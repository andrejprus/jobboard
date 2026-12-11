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
$performanceFixture = getenv('JOBBOARD_HTTP_BENCH_ID');
if (is_string($performanceFixture) && preg_match('/^[a-f0-9]{32}$/D', $performanceFixture)) {
    header('X-JobBoard-Perf-Fixture: '.$performanceFixture);
}
$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$file = realpath($public.rawurldecode($uri ?: '/'));
if (is_string($file) && is_file($file) && (
    str_starts_with($file, $public.'/build/') || str_starts_with($file, $public.'/pwa/') || str_starts_with($file, $public.'/maps/')
    || in_array($file, [$public.'/favicon.png', $public.'/manifest.webmanifest', $public.'/service-worker.js'], true)
)) {
    if ($file === $public.'/manifest.webmanifest') {
        header('Content-Type: application/manifest+json');
        readfile($file);

        return true;
    }

    if (getenv('JOBBOARD_LAB_COMPRESSION') === '1') {
        $type = match (pathinfo($file, PATHINFO_EXTENSION)) {
            'js' => 'text/javascript',
            'css' => 'text/css',
            'svg' => 'image/svg+xml',
            default => null,
        };
        if ($type !== null) {
            header('Content-Type: '.$type);
            ob_start('ob_gzhandler');
            readfile($file);

            return true;
        }
    }

    return false;
}

if (getenv('JOBBOARD_LAB_COMPRESSION') === '1') {
    ob_start('ob_gzhandler');
}

require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->usePublicPath($public);
$app->booted(fn () => app(Vite::class)->useHotFile($fixture.'/unused-vite-hot-file'));
$app->handleRequest(Request::capture());
