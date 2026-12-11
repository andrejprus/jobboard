<?php

declare(strict_types=1);
use Composer\InstalledVersions;
use Illuminate\Database\Capsule\Manager;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$requiredExtensions = ['pdo_sqlite', 'zip', 'mbstring', 'intl', 'dom', 'fileinfo'];
$missing = array_values(array_filter($requiredExtensions, static fn (string $extension): bool => ! extension_loaded($extension)));
$sqlite = null;
if (extension_loaded('pdo_sqlite')) {
    $capsule = new Manager;
    $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
    $sqlite = $capsule->getConnection()->getServerVersion();
}
$result = [
    'os' => PHP_OS_FAMILY,
    'php' => PHP_VERSION,
    'laravel' => InstalledVersions::getPrettyVersion('laravel/framework'),
    'sqlite_pdo' => $sqlite,
    'missing_extensions' => $missing,
];
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
exit(PHP_VERSION_ID >= 80500 && $missing === [] ? 0 : 1);
