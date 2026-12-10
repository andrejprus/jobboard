<?php

declare(strict_types=1);
use Composer\InstalledVersions;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$requiredExtensions = ['pdo_sqlite', 'zip', 'mbstring', 'intl', 'dom', 'fileinfo'];
$missing = array_values(array_filter($requiredExtensions, static fn (string $extension): bool => ! extension_loaded($extension)));
$sqlite = extension_loaded('pdo_sqlite') ? (new PDO('sqlite::memory:'))->query('SELECT sqlite_version()')->fetchColumn() : null;
$result = [
    'os' => PHP_OS_FAMILY,
    'php' => PHP_VERSION,
    'laravel' => InstalledVersions::getPrettyVersion('laravel/framework'),
    'sqlite_pdo' => $sqlite,
    'missing_extensions' => $missing,
];
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
exit(PHP_VERSION_ID >= 80500 && $missing === [] ? 0 : 1);
