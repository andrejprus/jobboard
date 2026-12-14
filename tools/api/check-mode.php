<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    throw new RuntimeException('Для генератора нужен запуск из командной строки.');
}

// A missing argument vector or misspelled check flag must never trigger generation.
if (! isset($_SERVER['argv'][0]) || ! in_array(array_slice($_SERVER['argv'], 1), [[], ['--check']], true)) {
    fwrite(STDERR, "Для проверки укажите --check, для генерации запустите команду без аргументов.\n");
    exit(2);
}

return isset($_SERVER['argv'][1]);
