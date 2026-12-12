<?php

namespace App\Support\Icons;

use App\Models\Icons\IconEntry;
use Illuminate\Support\Facades\File;
use RuntimeException;

final class LucideIconCatalog
{
    public const LIBRARY = 'lucide';

    /** @return array{version: string, semantic: array<string, string>, directions: array<string, string>, icons: list<array<string, mixed>>} */
    public static function manifest(): array
    {
        return once(static function (): array {
            $manifest = File::json(resource_path('js/components/icons/catalog.generated.json'), flags: JSON_THROW_ON_ERROR);
            if (! is_string($manifest['version'] ?? null) || ! is_array($manifest['semantic'] ?? null)
                || ! is_array($manifest['directions'] ?? null) || ! is_array($manifest['icons'] ?? null) || $manifest['icons'] === []) {
                throw new RuntimeException('Invalid local Lucide icon catalog.');
            }

            return $manifest;
        });
    }

    public static function contains(string $code): bool
    {
        return self::canonical($code) !== null;
    }

    /** @return list<string> */
    public static function disabledCodes(): array
    {
        return array_keys(self::disabled());
    }

    /**
     * An existing selection survives deactivation. A disabled historical alias only
     * blocks that alias, while disabling a Lucide glyph also blocks all its aliases.
     */
    public static function selectable(string $code, ?string $current = null): bool
    {
        $canonical = self::canonical($code);
        if ($canonical === null || $code === $current) {
            return $canonical !== null;
        }
        $disabled = self::disabled();

        return ! isset($disabled[$code]) && ! isset($disabled[$canonical]);
    }

    /** @return array<string, true> */
    private static function disabled(): array
    {
        return once(static function (): array {
            $codes = IconEntry::query()->whereIn('library', [self::LIBRARY, 'tabler'])
                ->where('is_active', false)->orderBy('code')->pluck('code');

            return array_fill_keys($codes->filter(self::contains(...))->all(), true);
        });
    }

    public static function canonical(string $code): ?string
    {
        if (strlen($code) > 100 || ! preg_match('/^(?:lucide:|tabler:)?[a-z0-9]+(?:-[a-z0-9]+)*$/D', $code)) {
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
