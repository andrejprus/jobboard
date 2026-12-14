<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;

// One-use request for a single HTTPS origin, nonce and compressed payload.
/** @return array{string, string, int, string} Generated for one publication request. */
function installationParameters(): array
{
    return ['__KEY_HASH__', '__BODY_HASH__', (int) '__EXPIRES_AT__', '__BULK__'];
}

[$expectedKeyHash, $expectedBodyHash, $expiresAt, $mode] = installationParameters();
ini_set('display_errors', '0');
header('Content-Type: application/json');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
    || ($_SERVER['HTTP_HOST'] ?? '') !== '__HOST__'
    || time() > $expiresAt
    || ! hash_equals($expectedKeyHash, hash('sha256', $_SERVER['HTTP_X_JOBBOARD_RELEASE_KEY'] ?? ''))) {
    http_response_code(404);
    exit;
}
@set_time_limit(240);
$step = 'payload';
try {
    if (! hash_equals($expectedBodyHash, hash_file('sha256', 'php://input')) || ! unlink(__FILE__)) {
        throw new RuntimeException;
    }
    $bulk = $mode === 'yes';
    if ($bulk) {
        $incoming = fopen('php://input', 'rb');
        if (! $incoming || ! stream_filter_append($incoming, 'zlib.inflate', STREAM_FILTER_READ, ['window' => 31])) {
            throw new RuntimeException;
        }
        $payload = ['op' => 'apply'];
    } else {
        $incoming = file_get_contents('php://input', length: 10 * 1024 * 1024 + 1);
        $payload = json_decode(gzdecode($incoming, 24 * 1024 * 1024), true, flags: JSON_THROW_ON_ERROR);
        $incoming = null;
    }
    $step = 'boot';
    require __DIR__.'/vendor/autoload.php';
    $app = require __DIR__.'/bootstrap/app.php';
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    if (! $app->isProduction() || ! in_array(config('database.default'), ['sqlite', 'mariadb'], true) || ! request()->isSecure()
        || parse_url(config('app.url'), PHP_URL_HOST) !== '__HOST__'
        || ! is_dir(__DIR__.'/.jobboard-deploy.lock')) {
        throw new RuntimeException;
    }
    $step = 'operation';
    if (config('database.default') === 'mariadb') {
        installationRequire(config('app.url') === 'https://jobboard.prus.dev' && app()->isProduction(), 'unexpected destination');
        $result = publicationDispatch($payload);
    } else {
        $result = installationDispatch($payload, $incoming);
    }
    echo json_encode(['ok' => true, 'result' => $result], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
} catch (Throwable $failure) {
    echo json_encode(['ok' => false, 'stage' => $step, 'class' => get_class($failure), 'line' => $failure->getLine(),
        'where' => basename($failure->getFile()), 'reason' => $failure instanceof InstallationMismatch ? $failure->getMessage() : 'rejected']);
}

/* __INSTALLATION__ */
