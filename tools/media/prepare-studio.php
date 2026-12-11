<?php

declare(strict_types=1);

$source = $argv[1] ?? '';
$sheet = is_file($source) ? imagecreatefrompng($source) : false;
if (! $sheet || imagesx($sheet) % 4 !== 0 || imagesy($sheet) % 4 !== 0) {
    fwrite(STDERR, "A 4×4 PNG contact sheet is required.\n");
    exit(1);
}
$folder = dirname(__DIR__, 2).'/database/data/media/studio';
$scenes = [
    'software' => 'A software studio with unbranded monitors',
    'healthcare' => 'A medical examination room',
    'education' => 'A university lecture hall',
    'construction' => 'Construction equipment at a work site',
    'finance' => 'A finance office meeting room',
    'logistics' => 'Shelving in a distribution warehouse',
    'energy' => 'Wind turbines beside an electrical substation',
    'hospitality' => 'A hotel reception and seating area',
    'science' => 'Equipment in a research laboratory',
    'automotive' => 'A car lift in a repair workshop',
    'restaurant' => 'A professional kitchen with plated food',
    'agriculture' => 'Agricultural equipment in a farm building',
    'manufacturing' => 'Robots on a manufacturing line',
    'design' => 'Materials and mock-ups in a design studio',
    'retail' => 'Shelving and displays in a retail shop',
    'onboarding' => 'A meeting table in an office',
];
$cellWidth = intdiv(imagesx($sheet), 4);
$cellHeight = intdiv(imagesy($sheet), 4);
$entries = [];
foreach ($scenes as $code => $description) {
    $index = count($entries);
    $x = ($index % 4) * $cellWidth + 3;
    $y = intdiv($index, 4) * $cellHeight + 3;
    $image = imagecrop($sheet, ['x' => $x, 'y' => $y, 'width' => $cellWidth - 6, 'height' => $cellHeight - 6]);
    $file = "images/{$code}.webp";
    if (! $image || ! imagewebp($image, $folder.'/'.$file, 86)) {
        throw new RuntimeException("Unable to encode {$code}.");
    }
    $entries[$code] = [
        'original_filename' => $code.'.webp',
        'local_path' => $file,
        'type' => 'image',
        'mime' => 'image/webp',
        'bytes' => filesize($folder.'/'.$file),
        'width' => imagesx($image),
        'height' => imagesy($image),
        'sha256' => hash_file('sha256', $folder.'/'.$file),
        'source' => 'OpenAI ImageGen',
        'license' => 'original-generated-output',
        'attribution' => 'JobBoard synthetic studio collection',
        'generation_status' => 'generated',
        'demonstration' => true,
        'related_entity_type' => 'workplace-scene',
        'related_entity_identifier' => $code,
        'description' => $description,
    ];
}
$manifest = $folder.'/manifest.json';
if (is_file($manifest)) {
    $previous = json_decode(file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR);
    $entries += array_filter($previous['assets'] ?? [], fn (array $entry) => $entry['generation_status'] !== 'generated');
}
file_put_contents($folder.'/manifest.json', json_encode(['schema_version' => 1, 'assets' => $entries], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
