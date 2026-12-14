<?php

declare(strict_types=1);

/** Offline verification of the released collection, optionally against its original, unextracted ZIP. */
function verifyPortrait(bool $valid, string $reason): void
{
    if (! $valid) {
        throw new RuntimeException($reason);
    }
}

function inspectPortrait(string $bytes, string $name, string $sha256, int $type): void
{
    verifyPortrait(hash('sha256', $bytes) === $sha256, 'Checksum mismatch: '.$name);
    $size = @getimagesizefromstring($bytes);
    verifyPortrait($size !== false && $size[0] === 400 && $size[1] === 400 && $size[2] === $type, 'Unexpected image metadata: '.$name);
    verifyPortrait(@imagecreatefromstring($bytes) !== false, 'Cannot decode: '.$name);
}

function verifyTablerCollection(?string $zip): array
{
    $root = dirname(__DIR__, 2).'/database/data/media/avatars/tabler';
    $manifest = json_decode((string) file_get_contents($root.'/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
    verifyPortrait($manifest['source'] === 'tabler' && $manifest['version'] === '2.0.0'
        && $manifest['source_url'] === 'https://tabler.io/avatars' && $manifest['license'] === 'https://tabler.io/avatars.md'
        && $manifest['archive_sha256'] === '163f5c6446a31fdfba1d09225f32d77235b9e81008cf2d9b89f4323d948b9f08'
        && count($manifest['images']) === 510, 'Unexpected Tabler Avatars release.');
    $archive = null;
    if ($zip !== null) {
        verifyPortrait(is_file($zip) && hash_file('sha256', $zip) === $manifest['archive_sha256'], 'Unexpected ZIP checksum.');
        $archive = new ZipArchive;
        verifyPortrait($archive->open($zip, ZipArchive::CHECKCONS | ZipArchive::RDONLY) === true, 'Cannot read ZIP.');
    }

    $files = $hashes = $keys = $excluded = [];
    foreach ($manifest['images'] as $image) {
        $key = $image['key'];
        $file = $key.'.webp';
        verifyPortrait(preg_match('/^[0-9a-f]{32}$/D', $key) === 1 && ! isset($keys[$key])
            && $image['file'] === $file && $image['original'] === 'webp/'.$file
            && $image['original_sha256'] === $image['sha256'] && $image['width'] === 400 && $image['height'] === 400
            && is_bool($image['assignable']), 'Invalid portrait: '.$key);
        $keys[$key] = true;
        if (! $image['assignable']) {
            $excluded[] = $key;
        }
        $local = $root.'/images/'.$file;
        verifyPortrait(is_file($local) && ! is_link($local), 'Missing original: '.$file);
        inspectPortrait((string) file_get_contents($local), $file, $image['sha256'], IMAGETYPE_WEBP);
        $formats = [
            'webp/'.$file => IMAGETYPE_WEBP, 'jpg/'.$key.'.jpg' => IMAGETYPE_JPEG,
            'png/'.$key.'.png' => IMAGETYPE_PNG, 'png-transparent/'.$key.'.png' => IMAGETYPE_PNG,
            'webp-transparent/'.$file => IMAGETYPE_WEBP,
        ];
        foreach ([$image, ...$image['variants']] as $source) {
            $path = $source['original'];
            $hash = $source['sha256'];
            verifyPortrait(isset($formats[$path]) && preg_match('/^[a-f0-9]{64}$/D', $hash) === 1
                && ! isset($hashes[$hash]) && ! isset($files[$path]), 'Duplicate or invalid variant: '.$path);
            if ($archive !== null) {
                inspectPortrait((string) $archive->getFromName($path), $path, $hash, $formats[$path]);
            }
            $files[$path] = $hashes[$hash] = true;
            unset($formats[$path]);
        }
        verifyPortrait($formats === [], 'Missing variant: '.$key);
    }

    $stored = array_diff(scandir($root.'/images'), ['.', '..']);
    verifyPortrait(count($stored) === count($keys), 'Unexpected file in the local catalog.');
    verifyPortrait($archive === null || $archive->numFiles === count($files), 'Unexpected archive contents.');
    $archive?->close();
    sort($excluded);
    $review = hash('sha256', implode("\n", $excluded));
    verifyPortrait($review === '2b022c28701ec5dfbac2689201812c06c2ec175677104077a2d5cc22400fb56e',
        'The list of reviewed exclusions changed. Review all affected portraits before updating its digest.');

    return [
        'version' => $manifest['version'], 'portraits' => count($keys), 'assignable' => count($keys) - count($excluded),
        'excluded' => count($excluded), 'excluded_sha256' => $review, 'manifest_files' => count($files),
        'verified_zip_files' => $archive === null ? 0 : count($files),
    ];
}

try {
    $arguments = $_SERVER['argv'] ?? [];
    verifyPortrait(PHP_SAPI === 'cli' && isset($arguments[0]) && count($arguments) <= 2, 'Usage: php tools/avatars/verify-catalog.php [official.zip]');
    echo json_encode(verifyTablerCollection($arguments[1] ?? null), JSON_THROW_ON_ERROR).PHP_EOL;
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
}
