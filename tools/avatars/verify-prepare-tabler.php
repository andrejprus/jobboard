<?php

declare(strict_types=1);

function runPreparation(string ...$arguments): array
{
    $process = proc_open([PHP_BINARY, __DIR__.'/prepare-tabler.php', ...$arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [proc_close($process), $output, $error];
}

function expect(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

$fixture = sys_get_temp_dir().'/jobboard-avatar-fixture-'.bin2hex(random_bytes(6));
mkdir($fixture, 0700);

try {
    $image = imagecreatetruecolor(3, 5);
    $webpPath = $fixture.'/first.webp';
    $variantPath = $fixture.'/variant.png';
    $secondPath = $fixture.'/second.png';
    imagefill($image, 0, 0, imagecolorallocate($image, 10, 40, 120));
    imagewebp($image, $webpPath);
    imagepng($image, $variantPath);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    imagefill($image, 0, 0, imagecolorallocatealpha($image, 200, 30, 60, 127));
    imagepng($image, $secondPath);

    $archive = $fixture.'/fixture.zip';
    $zip = new ZipArchive;
    $zip->open($archive, ZipArchive::CREATE);
    $zip->addFile($webpPath, 'webp/first.webp');
    $zip->addFile($variantPath, 'png/first.png');
    $zip->addFile($secondPath, 'png/second.png');
    $zip->addFromString('README.txt', 'Synthetic fixture with no portraits.');
    $zip->close();
    $archiveSha256 = hash_file('sha256', $archive);

    [$status, $output, $error] = runPreparation('inventory', $archive);
    expect($status === 0, 'Inventory failed: '.$output.$error);
    $inventory = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
    expect($inventory['archive_sha256'] === $archiveSha256, 'Inventory hash differs from the archive bytes.');
    expect(array_column($inventory['images'], 'original') === ['png/first.png', 'png/second.png', 'webp/first.webp'], 'Inventory missed or added an entry.');
    expect($inventory['images'][2]['sha256'] === hash_file('sha256', $webpPath), 'Inventory hash differs from the archive entry bytes.');

    $reviewPath = $fixture.'/review.json';
    $review = [
        'version' => 'fixture',
        'license' => 'https://example.com/fixture-license',
        'archive_sha256' => $archiveSha256,
        'portraits' => [
            ['key' => 'portrait-a', 'original' => 'webp/first.webp', 'variants' => ['png/first.png'], 'assignable' => true],
            ['key' => 'portrait-b', 'original' => 'png/second.png', 'variants' => [], 'assignable' => false],
        ],
    ];
    file_put_contents($reviewPath, json_encode($review, JSON_THROW_ON_ERROR));
    $destination = $fixture.'/prepared';
    mkdir($destination);
    file_put_contents($destination.'/LICENSE.md', 'local license notes');

    [$status, $output, $error] = runPreparation('prepare', $archive, $reviewPath, $destination);
    expect($status === 0, 'Preparation failed: '.$output.$error);
    $manifestPath = $destination.'/manifest.json';
    $manifestContents = file_get_contents($manifestPath);
    $manifest = json_decode($manifestContents, true, flags: JSON_THROW_ON_ERROR);
    expect($manifest['source'] === 'tabler', 'Manifest source cannot be imported.');
    expect($manifest['version'] === 'fixture' && $manifest['archive_sha256'] === $archiveSha256 && $manifest['license'] === $review['license'], 'Manifest lost source provenance.');
    expect(array_column($manifest['images'], 'key') === ['portrait-a', 'portrait-b'], 'Preparation must emit one WebP per reviewed portrait.');
    expect(array_column($manifest['images'], 'assignable') === [true, false], 'Preparation must preserve manual assignment decisions.');
    expect($manifest['images'][0]['original'] === 'webp/first.webp', 'Manifest lost the original path.');
    expect($manifest['images'][0]['variants'][0]['original'] === 'png/first.png', 'Manifest lost the reviewed duplicate path.');
    expect($manifest['images'][0]['original_sha256'] === hash_file('sha256', $webpPath), 'Manifest lost the original checksum.');
    expect(file_get_contents($destination.'/images/portrait-a.webp') === file_get_contents($webpPath), 'Preparation re-encoded a native WebP.');
    $converted = imagecreatefromwebp($destination.'/images/portrait-b.webp');
    expect(imagecolorsforindex($converted, imagecolorat($converted, 0, 0))['alpha'] === 127, 'WebP conversion lost PNG transparency.');
    expect(file_get_contents($destination.'/LICENSE.md') === 'local license notes', 'Preparation overwrote the local license file.');

    foreach ($manifest['images'] as $entry) {
        $imagePath = $destination.'/images/'.$entry['file'];
        expect(array_slice(getimagesize($imagePath), 0, 3) === [3, 5, IMAGETYPE_WEBP], 'Output has the wrong format or dimensions.');
        expect([$entry['width'], $entry['height']] === [3, 5], 'Manifest has the wrong dimensions.');
        expect(hash_file('sha256', $imagePath) === $entry['sha256'], 'Manifest has the wrong output checksum.');
    }

    [$status] = runPreparation('prepare', $archive, $reviewPath, $destination);
    expect($status !== 0 && file_get_contents($manifestPath) === $manifestContents, 'Preparation overwrote an existing bundle.');

    $repeat = $fixture.'/repeat';
    [$status] = runPreparation('prepare', $archive, $reviewPath, $repeat);
    expect($status === 0 && file_get_contents($repeat.'/manifest.json') === $manifestContents, 'The same archive and review yielded different manifests.');

    $incomplete = $fixture.'/incomplete';
    $review['portraits'][0]['variants'] = [];
    file_put_contents($reviewPath, json_encode($review, JSON_THROW_ON_ERROR));
    [$status, , $error] = runPreparation('prepare', $archive, $reviewPath, $incomplete);
    expect($status !== 0 && str_contains($error, 'png/first.png') && ! file_exists($incomplete), 'Preparation accepted an unreviewed archive entry.');

    $review['portraits'][0]['variants'] = ['png/first.png'];
    $review['archive_sha256'] = str_repeat('0', 64);
    file_put_contents($reviewPath, json_encode($review, JSON_THROW_ON_ERROR));
    [$status, , $error] = runPreparation('prepare', $archive, $reviewPath, $incomplete);
    expect($status !== 0 && str_contains($error, 'SHA-256') && ! file_exists($incomplete), 'Preparation accepted a review of another archive.');

    echo "Tabler archive preparation verified\n";
} finally {
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($files as $file) {
        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
    }
    rmdir($fixture);
}
