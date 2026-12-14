<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;

/** @return array{string, string, int} Generated for one publication request. */
function mysqlRequestParameters(): array
{
    return ['__KEY_HASH__', '__BODY_HASH__', (int) '__EXPIRES_AT__'];
}

[$expectedKeyHash, $expectedBodyHash, $expiresAt] = mysqlRequestParameters();
ini_set('display_errors', '0');
header('Content-Type: application/json');
header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ($_SERVER['HTTP_HOST'] ?? '') !== '__HOST__'
    || time() > $expiresAt
    || ! hash_equals($expectedKeyHash, hash('sha256', $_SERVER['HTTP_X_JOBBOARD_RELEASE_KEY'] ?? ''))) {
    http_response_code(404);
    exit;
}
@set_time_limit(180);
$phase = 'payload';
try {
    $body = file_get_contents('php://input', length: 6 * 1024 * 1024 + 1);
    if (! hash_equals($expectedBodyHash, hash('sha256', $body)) || ! unlink(__FILE__)) {
        throw new RuntimeException;
    }
    $input = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
    unset($body);
    $phase = 'bootstrap';
    require __DIR__.'/vendor/autoload.php';
    $app = require __DIR__.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    if (! $app->isProduction() || ! request()->isSecure() || config('app.url') !== 'https://__HOST__'
        || $app->configurationIsCached() || ! is_dir(__DIR__.'/.jobboard-deploy.lock')) {
        throw new RuntimeException;
    }
    $result = mysqlBridgeDispatch($input, $phase);
    echo json_encode(['ok' => true, 'result' => $result], JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    $detail = $e instanceof QueryException ? ($e->errorInfo[1] ?? null) : null;
    echo json_encode(['ok' => false, 'phase' => $phase, 'type' => get_class($e), 'driver' => $detail,
        'code' => $e->getCode(), 'file' => basename($e->getFile()), 'line' => $e->getLine(),
        'issue' => $e instanceof BridgeMismatch ? $e->getMessage() : 'rejected']);
}

/* __OPERATIONS__ */
