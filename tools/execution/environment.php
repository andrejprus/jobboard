<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Illuminate\Database\Capsule\Manager;

$requiredExtensions = ['pdo_sqlite', 'zip', 'mbstring', 'intl', 'dom', 'fileinfo'];
$missing = array_values(array_filter($requiredExtensions, static fn (string $extension): bool => ! extension_loaded($extension)));
$version = phpversion();
$supported = version_compare($version, '8.5.0', '>=') && $missing === [];
$laravel = null;
$sqlite = null;
// Сначала проверяем среду, чтобы Composer не прервал вывод диагностики на несовместимом PHP.
if ($supported) {
    require dirname(__DIR__, 2).'/vendor/autoload.php';
    $laravel = InstalledVersions::getPrettyVersion('laravel/framework');
    $capsule = new Manager;
    $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:']);
    $sqlite = $capsule->getConnection()->getServerVersion();
}
$result = [
    'os' => PHP_OS_FAMILY,
    'php' => $version,
    'laravel' => $laravel,
    'sqlite_pdo' => $sqlite,
    'missing_extensions' => $missing,
];
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
exit($supported ? 0 : 1);
