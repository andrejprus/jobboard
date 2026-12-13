<?php

declare(strict_types=1);

/** Only the build and application trees belong to the publisher. Never traverse the document root. */
function replaceJobboardCode(string $root, string $stage, array $files): int
{
    $trees = ['app', 'config', 'lang', 'resources', 'routes', 'vendor', 'build', 'database/data',
        'database/factories', 'database/migrations', 'database/seeders'];
    $fixed = ['artisan', 'composer.json', 'composer.lock', 'bootstrap/app.php', 'bootstrap/providers.php',
        'index.php', 'service-worker.js', 'favicon.png', 'robots.txt'];
    $remove = [];
    foreach (['index.php', 'build/manifest.json', 'app/Providers/AppServiceProvider.php', 'vendor/autoload.php',
        'config/app.php', 'routes/web.php', 'resources/android/jobboard.apk', 'bootstrap/app.php'] as $required) {
        if (empty($files[$required])) {
            throw new RuntimeException('Неполный выпуск для переустановки.');
        }
    }
    foreach ($files as $name => $hash) {
        $path = $root.'/'.$name;
        $owned = in_array($name, $fixed, true) || preg_match('~^(pwa|maps)/~', $name);
        foreach ($trees as $tree) {
            $owned = $owned || str_starts_with($name, $tree.'/');
        }
        if (! $owned || realpath(dirname($path)) !== dirname($path) || ! is_writable(dirname($path))
            || is_link($path) || (file_exists($path) && ! is_file($path))
            || ! hash_equals($hash, hash_file('sha256', $stage.'/'.$name))) {
            throw new RuntimeException('Проверка путей перед переустановкой не пройдена.');
        }
        if (is_file($path)) {
            $remove[$path] = true;
        }
    }
    foreach ($trees as $tree) {
        $base = $root.'/'.$tree;
        if (! is_dir($base) || realpath($base) !== $base || ! is_dir($stage.'/'.$tree)) {
            throw new RuntimeException('Проверьте состав каталогов приложения.');
        }
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
        foreach ($items as $item) {
            if ($item->isLink() || ! $item->isFile() || ! is_writable($item->getPath())) {
                throw new RuntimeException('Небезопасный путь в каталоге кода.');
            }
            if (preg_match('/^(?:\.env|\.htaccess|\.htpasswd|\.user\.ini|php\.ini)|\.(?:sqlite\d*|db)(?:$|[-.])/i', $item->getFilename())) {
                continue;
            }
            $remove[$item->getPathname()] = true;
        }
    }

    // Only switch after every staged file is verified. Keep hosting rules and runtime storage in place.
    $index = $root.'/index.php';
    $wait = $stage.'/maintenance.php';
    if (! is_file($root.'/.env') || is_link($root.'/.env') || ! is_file($root.'/.htaccess')
        || ! file_put_contents($wait, '<?php http_response_code(503); header("Retry-After: 15");')
        || ! rename($wait, $index)) {
        throw new RuntimeException('Не удалось начать переустановку.');
    }
    unset($remove[$index]);
    foreach ($remove as $path => $_) {
        if (! unlink($path)) {
            throw new RuntimeException('Ошибка удаления старого кода.');
        }
    }
    foreach ($files as $name => $hash) {
        if ($name !== 'index.php' && ! rename($stage.'/'.$name, $root.'/'.$name)) {
            throw new RuntimeException('Ошибка установки кода.');
        }
    }
    if (! rename($stage.'/index.php', $index)) {
        throw new RuntimeException('Не удалось включить выпуск.');
    }

    return count($remove) + 1;
}
