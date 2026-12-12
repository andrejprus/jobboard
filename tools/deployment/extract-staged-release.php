<?php

declare(strict_types=1);

$expectedKeyHash = '__KEY_HASH__';
$expectedArchiveHash = '__ARCHIVE_HASH__';
$expiresAt = __EXPIRES_AT__;

$key = $_SERVER['HTTP_X_JOBBOARD_RELEASE_KEY'] ?? '';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || time() > $expiresAt || ! hash_equals($expectedKeyHash, hash('sha256', $key))) {
    http_response_code(404);
    exit;
}

header('Content-Type: application/x-ndjson');
header('Cache-Control: no-store');
ini_set('display_errors', '0');
@set_time_limit(120);

$archivePath = __DIR__.'/.jobboard-deploy.lock/release.zip';
$archive = new ZipArchive;

try {
    if (! hash_equals($expectedArchiveHash, (string) hash_file('sha256', $archivePath)) || $archive->open($archivePath, ZipArchive::RDONLY) !== true) {
        throw new RuntimeException('Архив выпуска не прошёл проверку.');
    }
    $directories = [];
    $content = hash_init('sha256');
    for ($index = 0; $index < $archive->numFiles; $index++) {
        $entry = $archive->statIndex($index);
        $path = $entry['name'];
        $parts = explode('/', $path);
        $first = array_shift($parts);
        if (! in_array($first, ['jobboard', 'public_html'], true) || $parts === [] || str_contains($path, '\\')) {
            throw new RuntimeException('В архиве недопустимый путь.');
        }
        foreach ($parts as $part) {
            if ($part === '' || $part === '.' || $part === '..' || str_starts_with($part, '.env')
                || preg_match('/\.(?:sqlite[0-9]*|db)(?:$|[-.])/i', $part)) {
                throw new RuntimeException('В архиве недопустимый путь.');
            }
        }

        $destination = __DIR__.'/'.implode('/', $parts);
        $directory = dirname($destination);
        if (! isset($directories[$directory])) {
            $parent = __DIR__;
            foreach (array_slice($parts, 0, -1) as $part) {
                $parent .= '/'.$part;
                if (is_link($parent) || (! is_dir($parent) && ! mkdir($parent, 0755))) {
                    throw new RuntimeException('Не удалось подготовить каталог выпуска.');
                }
            }
            $directories[$directory] = true;
        }
        if (is_link($destination)) {
            throw new RuntimeException('Обнаружена символическая ссылка вместо файла выпуска.');
        }
        $temporary = tempnam($directory, '.jobboard-stage-');
        if ($temporary === false) {
            throw new RuntimeException('Не удалось прочитать файл выпуска.');
        }
        try {
            $source = $archive->getStream($path);
            $output = fopen($temporary, 'wb');
            if ($source === false || $output === false) {
                throw new RuntimeException('Не удалось открыть промежуточный файл.');
            }
            $written = stream_copy_to_stream($source, $output);
            fclose($output);
            fclose($source);
            if ($written !== $entry['size'] || ! chmod($temporary, 0644) || ! rename($temporary, $destination)) {
                throw new RuntimeException('Не удалось разместить файл выпуска.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
        $digest = hash_file('sha256', $destination);
        if ($digest === false) {
            throw new RuntimeException('Не удалось проверить записанный файл выпуска.');
        }
        hash_update($content, $path."\0".$digest."\n");
        if (($index + 1) % 100 === 0) {
            echo json_encode(['count' => $index + 1])."\n";
            flush();
        }
    }

    echo json_encode(['count' => $archive->numFiles, 'complete' => true, 'content_sha256' => hash_final($content)])."\n";
} catch (Throwable $error) {
    echo json_encode(['error' => $error->getMessage()], JSON_UNESCAPED_UNICODE)."\n";
} finally {
    unlink(__FILE__);
}
