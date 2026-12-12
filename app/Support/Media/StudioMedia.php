<?php

namespace App\Support\Media;

use RuntimeException;

/**
 * @phpstan-type Scene array{
 *     original_filename:string, local_path:string, type:string, mime:string, bytes:int, width:int,
 *     height:int, sha256:string, source:string, license:string, description:string,
 *     attribution?:string, source_url?:string, license_url?:string, generation_status:string,
 *     demonstration:bool, related_entity_type:string, related_entity_identifier:string,
 *     alt_text:array<string,string>, category_codes?:list<string>
 * }
 */
final class StudioMedia
{
    /** @return array<string,Scene> */
    public static function entries(): array
    {
        $manifest = json_decode(file_get_contents(database_path('data/media/studio/manifest.json')), true, flags: JSON_THROW_ON_ERROR);
        if (($manifest['schema_version'] ?? null) !== 1 || ! is_array($manifest['assets'] ?? null) || ! $manifest['assets']) {
            throw new RuntimeException('Invalid studio media manifest.');
        }

        foreach ($manifest['assets'] as $entry) {
            if (! is_string($entry['local_path'] ?? null)) {
                throw new RuntimeException('Studio media entry has no local path.');
            }
        }

        return $manifest['assets'];
    }

    /** @return array<string,string> */
    public static function check(): array
    {
        $errors = [];
        $seen = [];
        $categories = [];
        foreach (self::entries() as $code => $entry) {
            if (! self::validPath($code, $entry['local_path'])) {
                $errors[$code] = 'Invalid file path.';

                continue;
            }
            $path = database_path('data/media/studio/'.$entry['local_path']);
            $metadata = is_file($path) && ! is_link($path) && is_readable($path) ? @getimagesize($path) : false;
            if ($metadata === false || $metadata['mime'] !== 'image/webp' || $metadata['mime'] !== $entry['mime']
                || $metadata[0] !== $entry['width'] || $metadata[1] !== $entry['height']
                || $entry['bytes'] < 1 || filesize($path) !== $entry['bytes'] || hash_file('sha256', $path) !== $entry['sha256']
                || empty($entry['description']) || empty($entry['source']) || empty($entry['license'])
                || empty($entry['original_filename']) || empty($entry['alt_text'])
                || $metadata[0] * $metadata[1] > 20_000_000 || @imagecreatefromwebp($path) === false) {
                $errors[$code] = 'Invalid file, dimensions, checksum or metadata.';

                continue;
            }
            if (isset($seen[$entry['sha256']])) {
                $errors[$code] = 'Duplicate of '.$seen[$entry['sha256']].'.';
            }
            $seen[$entry['sha256']] = $code;
            foreach ($entry['category_codes'] ?? [] as $category) {
                if (isset($categories[$category]) || ! preg_match('/^[a-z][a-z0-9_-]+$/D', $category)) {
                    $errors[$code] = 'Invalid or duplicate category cover.';
                }
                $categories[$category] = true;
            }
        }

        return $errors;
    }

    public static function path(string $code): string
    {
        $entry = self::entries()[$code] ?? throw new RuntimeException('Unknown studio media code: '.$code);
        if (! self::validPath($code, $entry['local_path'])) {
            throw new RuntimeException('Invalid studio media path.');
        }

        return database_path('data/media/studio/'.$entry['local_path']);
    }

    private static function validPath(string $code, string $path): bool
    {
        return preg_match('/^[a-z][a-z0-9-]+$/D', $code) && $path === 'images/'.$code.'.webp';
    }
}
