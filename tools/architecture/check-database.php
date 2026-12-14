<?php

declare(strict_types=1);

use JobBoard\Architecture\DatabaseArchitecture;

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
require __DIR__.'/database.php';

$checks = [
    'eloquent' => ['raw', 'table', 'join', 'builder', 'validation'],
    'raw-sql' => ['raw'],
    'table-names' => ['table', 'validation'],
    'relationships' => ['join'],
    'queries' => ['raw', 'table', 'join', 'builder'],
];
$check = $argv[1] ?? 'eloquent';
if (! isset($checks[$check])) {
    fwrite(STDERR, "Неизвестный режим проверки базы данных.\n");
    exit(2);
}

$arguments = array_slice($_SERVER['argv'] ?? [], 2);
$paths = null;
if ($arguments !== []) {
    if (array_shift($arguments) !== '--' || $arguments === []) {
        fwrite(STDERR, "Укажите проверяемые пути после --.\n");
        exit(2);
    }
    $paths = $arguments;
}

$violations = 0;
try {
    foreach (DatabaseArchitecture::project($root, $paths) as $finding) {
        if (! in_array($finding['rule'], $checks[$check], true)) {
            continue;
        }
        $violations++;
        printf("%s:%d [%s] %s::%s — %s\n", $finding['file'], $finding['line'], $finding['rule'],
            $finding['class'], $finding['method'], $finding['fix']);
    }
} catch (InvalidArgumentException $exception) {
    fwrite(STDERR, "Неизвестный путь PHP. Укажите существующий файл проекта после --.\n");
    exit(2);
}

if ($violations > 0) {
    fprintf(STDERR, "Database architecture violations: %d\n", $violations);
    exit(1);
}

echo "Database architecture passed\n";
