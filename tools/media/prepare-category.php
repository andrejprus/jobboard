<?php

use App\Support\Integrations\WebpImage;

require dirname(__DIR__, 2).'/vendor/autoload.php';

// Encode a reviewed local original. This tool is never invoked by a seeder or HTTP request.
$arguments = $_SERVER['argv'] ?? [];
if (PHP_SAPI !== 'cli' || count($arguments) !== 3 || ! preg_match('/^[a-z][a-z0-9-]+$/D', $arguments[1])) {
    throw new InvalidArgumentException('Usage: php tools/media/prepare-category.php category-code path/to/original.png');
}

[, $code, $input] = $arguments;
$folder = dirname(__DIR__, 2).'/database/data/media/studio';
$manifest = $folder.'/manifest.json';
$data = json_decode(file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR);
$plan = json_decode(file_get_contents(dirname(__DIR__).'/execution/workplace-media.json'), true, flags: JSON_THROW_ON_ERROR);
$scene = $plan['scenes'][$code] ?? throw new InvalidArgumentException('Unknown category.');
if (! is_file($input) || ! hash_equals($scene['original_sha256'], hash_file('sha256', $input))) {
    throw new RuntimeException('Unexpected source file.');
}

$bytes = WebpImage::encodeFile($input, 1200) ?? throw new RuntimeException('Unable to prepare image.');
$path = 'images/'.$code.'.webp';
[$width, $height] = getimagesizefromstring($bytes);
if ($width < 800 || $height < 450 || $width <= $height) {
    throw new RuntimeException('A landscape original of at least 800 × 450 is required.');
}

$hash = hash('sha256', $bytes);
foreach ($data['assets'] as $existing => $entry) {
    if ($existing !== $code && $entry['sha256'] === $hash) {
        throw new RuntimeException('This scene has already been published as '.$existing);
    }
}
$target = $folder.'/'.$path;
if (is_file($target) && hash_file('sha256', $target) !== $hash) {
    throw new RuntimeException('Refusing to overwrite an existing studio file. Use a new code.');
}
if (! is_file($target) && file_put_contents($target, $bytes, LOCK_EX) !== strlen($bytes)) {
    throw new RuntimeException('Could not write category image.');
}
$data['assets'][$code] = [
    'original_filename' => $scene['original_filename'], 'original_sha256' => $scene['original_sha256'],
    'local_path' => $path, 'type' => 'image', 'mime' => 'image/webp',
    'bytes' => strlen($bytes), 'width' => $width, 'height' => $height, 'sha256' => $hash,
    'source' => 'OpenAI ImageGen', 'license' => 'original-generated-output',
    'attribution' => 'Synthetic studio collection', 'generation_status' => 'generated',
    'demonstration' => true, 'related_entity_type' => $scene['entity_type'] ?? 'category', 'related_entity_identifier' => $scene['category'],
    'description' => $scene['description'],
] + ($data['assets'][$code] ?? []);
file_put_contents($manifest, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n", LOCK_EX);
