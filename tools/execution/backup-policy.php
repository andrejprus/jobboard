<?php

declare(strict_types=1);

use App\Services\SystemHealth\SystemHealth;
use Illuminate\Contracts\Console\Kernel;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$console = $app->make(Kernel::class);
$status = $console->call('schedule:list', ['--json' => true]);
$events = json_decode($console->output(), true, flags: JSON_THROW_ON_ERROR);
$commands = array_column($events, 'command');
$policy = $app->make(SystemHealth::class)->backupStatus();
$allowed = $status === 0 && $commands === ['prune-expired-talent-entries']
    && $policy === ['scheduled' => false, 'managed_restore_points' => 0];

echo json_encode(['policy' => $policy, 'scheduleVerified' => $allowed], JSON_THROW_ON_ERROR).PHP_EOL;
exit($allowed ? 0 : 1);
