<?php

declare(strict_types=1);

const TABLER_SOURCE_URL = 'https://tabler.io/avatars';
const TABLER_ARCHIVE_URL = 'https://r.tabler.io/buy-avatars';
const MAX_IMAGE_BYTES = 24 * 1024 * 1024;
const MAX_IMAGE_PIXELS = 12_000_000;
const ARCHIVE_IMAGE_TYPES = [
    'jpg' => IMAGETYPE_JPEG,
    'jpeg' => IMAGETYPE_JPEG,
    'png' => IMAGETYPE_PNG,
    'webp' => IMAGETYPE_WEBP,
];

function archiveBytes(ZipArchive $archive, int $index, string $original): string
{
    $bytes = $archive->getFromIndex($index, MAX_IMAGE_BYTES + 1);
    if ($bytes === false || $bytes === '' || strlen($bytes) > MAX_IMAGE_BYTES) {
        throw new RuntimeException("Cannot read archive image: {$original}");
    }

    return $bytes;
}

function inspectArchive(ZipArchive $archive): array
{
    $images = [];
    for ($index = 0; $index < $archive->numFiles; $index++) {
        $entry = $archive->statIndex($index);
        if ($entry === false) {
            throw new RuntimeException("Cannot read ZIP entry {$index}.");
        }

        $original = $entry['name'];
        $extension = strtolower(pathinfo($original, PATHINFO_EXTENSION));
        if (! isset(ARCHIVE_IMAGE_TYPES[$extension]) || str_starts_with($original, '__MACOSX/') || str_starts_with(basename($original), '._')) {
            continue;
        }

        if (isset($images[$original]) || preg_match('~(?:^|/)\.{1,2}(?:/|$)|^/|//|[\\\\:\x00-\x1f]~u', $original) !== 0) {
            throw new RuntimeException("Invalid or duplicated archive path: {$original}");
        }
        if ($entry['size'] < 1 || $entry['size'] > MAX_IMAGE_BYTES) {
            throw new RuntimeException("Invalid archive image size: {$original}");
        }

        $bytes = archiveBytes($archive, $index, $original);
        $size = @getimagesizefromstring($bytes);
        if ($size === false || $size[2] !== ARCHIVE_IMAGE_TYPES[$extension] || $size[0] * $size[1] > MAX_IMAGE_PIXELS || @imagecreatefromstring($bytes) === false) {
            throw new RuntimeException("Unsupported or unreadable archive image: {$original}");
        }

        $images[$original] = [
            'original' => $original,
            'sha256' => hash('sha256', $bytes),
            'width' => $size[0],
            'height' => $size[1],
            'format' => $extension === 'jpeg' ? 'jpg' : $extension,
            'index' => $index,
        ];
    }

    if ($images === []) {
        throw new RuntimeException('The ZIP contains no JPG, PNG or WebP images.');
    }
    ksort($images, SORT_STRING);

    return $images;
}

function readReview(string $path, string $archiveSha256, array $images): array
{
    $contents = @file_get_contents($path);
    if ($contents === false) {
        throw new RuntimeException('Cannot read the review file.');
    }
    $review = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
    if (! is_array($review) || ($review['archive_sha256'] ?? null) !== $archiveSha256) {
        throw new RuntimeException('Review must match the ZIP SHA-256.');
    }
    if (! is_string($review['version'] ?? null) || trim($review['version']) === '' || ! is_string($review['license'] ?? null) ||
        filter_var($review['license'], FILTER_VALIDATE_URL) === false || ! str_starts_with($review['license'], 'https://')) {
        throw new RuntimeException('Review must record the source version and the HTTPS URL of the applicable terms.');
    }
    if (! is_array($review['portraits'] ?? null) || ! array_is_list($review['portraits']) || $review['portraits'] === []) {
        throw new RuntimeException('Review must contain a nonempty portraits list.');
    }

    $portraits = [];
    $reviewedPaths = [];
    $reviewedHashes = [];
    foreach ($review['portraits'] as $portrait) {
        $key = $portrait['key'] ?? null;
        if (! is_string($key) || ! preg_match('/\A[a-z0-9][a-z0-9_-]{0,99}\z/', $key) || isset($portraits[$key]) ||
            ! is_string($portrait['original'] ?? null) || ! is_bool($portrait['assignable'] ?? null) ||
            ! is_array($portrait['variants'] ?? null) || ! array_is_list($portrait['variants'])) {
            throw new RuntimeException('Each portrait needs a unique key, original path, variants list and boolean assignable flag.');
        }

        foreach ([$portrait['original'], ...$portrait['variants']] as $path) {
            if (! is_string($path) || ! isset($images[$path]) || isset($reviewedPaths[$path])) {
                throw new RuntimeException('The review names an unknown or duplicated archive image.');
            }
            $sha256 = $images[$path]['sha256'];
            if (isset($reviewedHashes[$sha256]) && $reviewedHashes[$sha256] !== $key) {
                throw new RuntimeException("The same archive image is assigned to multiple portraits: {$path}");
            }
            $reviewedPaths[$path] = true;
            $reviewedHashes[$sha256] = $key;
        }
        if ($images[$portrait['original']]['format'] !== 'webp') {
            foreach ($portrait['variants'] as $path) {
                if ($images[$path]['format'] === 'webp') {
                    throw new RuntimeException("Select an existing WebP as the original for {$key}.");
                }
            }
        }

        sort($portrait['variants'], SORT_STRING);
        $portraits[$key] = $portrait;
    }

    $missing = array_diff_key($images, $reviewedPaths);
    if ($missing !== []) {
        throw new RuntimeException('Unreviewed archive image: '.array_key_first($missing));
    }
    ksort($portraits, SORT_STRING);
    $review['portraits'] = $portraits;

    return $review;
}

function encodeWebp(string $bytes): string
{
    $image = imagecreatefromstring($bytes);
    imagepalettetotruecolor($image);
    imagesavealpha($image, true);

    ob_start();
    try {
        $encoded = imagewebp($image, null, 90);
        $webp = ob_get_contents();
    } finally {
        ob_end_clean();
    }

    if (! $encoded || $webp === false || $webp === '') {
        throw new RuntimeException('WebP conversion failed.');
    }

    return $webp;
}

function manifestJson(array $data): string
{
    return json_encode($data, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
}

function writeBundle(ZipArchive $archive, array $images, array $review, string $destination): void
{
    $destination = rtrim($destination, '/');
    $manifestPath = $destination.'/manifest.json';
    $imageDirectory = $destination.'/images';
    if ($destination === '' || file_exists($manifestPath) || is_link($manifestPath) || file_exists($imageDirectory) || is_link($imageDirectory)) {
        throw new RuntimeException('Choose an output without an existing images directory or manifest.');
    }
    if (! is_dir($destination) && ! @mkdir($destination, 0755)) {
        throw new RuntimeException('Cannot create the output directory.');
    }

    $stage = $destination.'/.prepare-'.bin2hex(random_bytes(6));
    if (! @mkdir($stage, 0700)) {
        throw new RuntimeException('Cannot create the staging directory.');
    }

    $entries = [];
    $hashes = [];
    $installedImages = false;
    $complete = false;
    try {
        if (! @mkdir($stage.'/images', 0755)) {
            throw new RuntimeException('Cannot create the staging images directory.');
        }
        foreach ($review['portraits'] as $portrait) {
            $original = $images[$portrait['original']];
            $bytes = archiveBytes($archive, $original['index'], $original['original']);
            if (hash('sha256', $bytes) !== $original['sha256']) {
                throw new RuntimeException('Archive contents changed during preparation.');
            }
            $webp = $original['format'] === 'webp' ? $bytes : encodeWebp($bytes);
            $sha256 = hash('sha256', $webp);
            $size = @getimagesizefromstring($webp);
            if ($size === false || array_slice($size, 0, 3) !== [$original['width'], $original['height'], IMAGETYPE_WEBP] || isset($hashes[$sha256])) {
                throw new RuntimeException('Invalid or duplicate output: '.$original['original']);
            }
            $hashes[$sha256] = true;

            $file = $portrait['key'].'.webp';
            if (@file_put_contents($stage.'/images/'.$file, $webp) !== strlen($webp)) {
                throw new RuntimeException("Cannot write output image: {$file}");
            }
            $entries[] = [
                'key' => $portrait['key'],
                'file' => $file,
                'original' => $original['original'],
                'original_sha256' => $original['sha256'],
                'sha256' => $sha256,
                'width' => $size[0],
                'height' => $size[1],
                'assignable' => $portrait['assignable'],
                'variants' => array_map(static fn (string $path): array => ['original' => $path, 'sha256' => $images[$path]['sha256']], $portrait['variants']),
            ];
        }

        $manifest = manifestJson([
            'source' => 'tabler',
            'version' => $review['version'],
            'source_url' => TABLER_SOURCE_URL,
            'archive_url' => TABLER_ARCHIVE_URL,
            'archive_sha256' => $review['archive_sha256'],
            'license' => $review['license'],
            'images' => $entries,
        ]);
        if (@file_put_contents($stage.'/manifest.json', $manifest) !== strlen($manifest)) {
            throw new RuntimeException('Cannot write the manifest.');
        }
        $installedImages = ! file_exists($imageDirectory) && ! is_link($imageDirectory) && @rename($stage.'/images', $imageDirectory);
        if (! $installedImages || ! @link($stage.'/manifest.json', $manifestPath)) {
            throw new RuntimeException('Cannot publish the bundle without replacing existing files.');
        }
        $complete = true;
    } finally {
        $uninstalledImages = $installedImages ? $imageDirectory : $stage.'/images';
        if (! $complete && is_dir($uninstalledImages)) {
            foreach (new FilesystemIterator($uninstalledImages) as $file) {
                unlink($file->getPathname());
            }
            rmdir($uninstalledImages);
        }
        if (is_file($stage.'/manifest.json')) {
            unlink($stage.'/manifest.json');
        }
        rmdir($stage);
    }
}

try {
    $arguments = $_SERVER['argv'] ?? [];
    $mode = $arguments[1] ?? '';
    $expected = match ($mode) {
        'inventory' => 3,
        'prepare' => 5,
        default => null,
    };
    if (PHP_SAPI !== 'cli' || count($arguments) !== $expected) {
        throw new RuntimeException("Usage:\n  php tools/avatars/prepare-tabler.php inventory ARCHIVE.zip\n  php tools/avatars/prepare-tabler.php prepare ARCHIVE.zip REVIEW.json OUTPUT_DIRECTORY");
    }
    if (! class_exists(ZipArchive::class) || ! function_exists('imagewebp') || ! (imagetypes() & IMG_WEBP)) {
        throw new RuntimeException('PHP ZIP and GD with WebP support are required.');
    }

    $archivePath = $arguments[2];
    $archiveSha256 = is_file($archivePath) ? @hash_file('sha256', $archivePath) : false;
    $archive = new ZipArchive;
    if ($archiveSha256 === false || $archive->open($archivePath, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
        throw new RuntimeException('Cannot open a consistent local ZIP archive.');
    }

    $images = inspectArchive($archive);
    if (@hash_file('sha256', $archivePath) !== $archiveSha256) {
        throw new RuntimeException('The ZIP SHA-256 changed during inspection.');
    }
    if ($mode === 'inventory') {
        echo manifestJson([
            'archive_sha256' => $archiveSha256,
            'images' => array_values(array_map(static function (array $image): array {
                unset($image['index']);

                return $image;
            }, $images)),
        ]);
    } else {
        $review = readReview($arguments[3], $archiveSha256, $images);
        writeBundle($archive, $images, $review, $arguments[4]);
        echo "Tabler bundle prepared.\n";
    }
    $archive->close();
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage()."\n");
    exit(1);
}
