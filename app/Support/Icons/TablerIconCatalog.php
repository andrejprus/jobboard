<?php

namespace App\Support\Icons;

use Illuminate\Support\Facades\File;
use RuntimeException;

final class TablerIconCatalog
{
    public const LIBRARY = 'tabler';

    /** @return array{version: string, semantic: array<string, string>, icons: list<array<string, mixed>>} */
    public static function manifest(): array
    {
        return once(static function (): array {
            $manifest = File::json(resource_path('js/components/icons/catalog.generated.json'), flags: JSON_THROW_ON_ERROR);
            if (! is_string($manifest['version'] ?? null) || ! is_array($manifest['semantic'] ?? null)
                || ! is_array($manifest['icons'] ?? null) || $manifest['icons'] === []) {
                throw new RuntimeException('Invalid local Tabler icon catalog.');
            }

            return $manifest;
        });
    }

    public static function contains(string $code): bool
    {
        return self::canonical($code) !== null;
    }

    public static function canonical(string $code): ?string
    {
        if (strlen($code) > 100 || ! preg_match('/^(tabler:)?[a-z0-9]+(?:-[a-z0-9]+)*$/D', $code)) {
            return null;
        }

        return self::identifiers()[$code] ?? null;
    }

    /** @return array<string, string> */
    private static function identifiers(): array
    {
        return once(static function (): array {
            $index = File::json(resource_path('js/components/icons/codes.generated.json'), flags: JSON_THROW_ON_ERROR);

            return $index;
        });
    }
}
