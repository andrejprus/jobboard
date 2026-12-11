<?php

namespace App\Support\Media;

use RuntimeException;

final class StudioMedia
{
    /** @return array<string, array{local_path: string, mime: string, bytes: int, width: int, height: int, sha256: string, description: string}> */
    public static function entries(): array
    {
        $manifest = json_decode(file_get_contents(database_path('data/media/studio/manifest.json')), true, flags: JSON_THROW_ON_ERROR);
        if (($manifest['schema_version'] ?? null) !== 1 || ! is_array($manifest['assets'] ?? null)) {
            throw new RuntimeException('Invalid studio media manifest.');
        }

        return $manifest['assets'];
    }

    /** @return array<string, string> */
    public static function check(): array
    {
        $errors = [];
        $seen = [];
        foreach (self::entries() as $code => $entry) {
            $path = database_path('data/media/studio/'.$entry['local_path']);
            $metadata = is_file($path) && is_readable($path) ? @getimagesize($path) : false;
            if (! preg_match('/^[a-z][a-z-]+$/D', $code) || $entry['local_path'] !== 'images/'.$code.'.webp'
                || $metadata === false || $metadata['mime'] !== $entry['mime']
                || $metadata[0] !== $entry['width'] || $metadata[1] !== $entry['height']
                || $entry['bytes'] < 1 || filesize($path) !== $entry['bytes'] || hash_file('sha256', $path) !== $entry['sha256']
                || empty($entry['description']) || empty($entry['source']) || empty($entry['license'])) {
                $errors[$code] = 'Invalid file, dimensions, checksum or metadata.';
            } elseif (isset($seen[$entry['sha256']])) {
                $errors[$code] = 'Duplicate of '.$seen[$entry['sha256']].'.';
            }
            $seen[$entry['sha256']] = $code;
        }

        return $errors;
    }

    public static function path(string $code): string
    {
        $entry = self::entries()[$code] ?? throw new RuntimeException('Unknown studio media code.');

        return database_path('data/media/studio/'.$entry['local_path']);
    }
}
