<?php

namespace App\Services\Companies;

use App\Enums\Companies\CompanyDocumentVisibility;
use App\Enums\Companies\CompanyMediaType;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use Illuminate\Support\Arr;

final class CompanyMedia
{
    public const FILE_PATTERN = '[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\.(?:jpg|png|webp)';

    public const MIME_TYPES = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

    public const TEXT_LIMITS = ['title' => 160, 'description' => 1500, 'caption' => 240, 'alt_text' => 200];

    public static function url(int $company, string $file): string
    {
        return route('audience.public.company-media.show', ['company' => $company, 'file' => $file], false);
    }

    public static function path(int $company, string $file): string
    {
        return "company-media/{$company}/{$file}";
    }

    public static function isAttached(Company $company, CompanyProfile $profile, string $file): bool
    {
        $type = CompanyMediaType::tryFrom($profile->media[$file] ?? '');

        return match ($type) {
            CompanyMediaType::Logo => $company->logo === self::url($company->id, $file),
            CompanyMediaType::Cover => $profile->cover_url === self::url($company->id, $file),
            null => false,
            default => $type->isGallery(),
        };
    }

    public static function isPublic(CompanyProfile $profile, string $file): bool
    {
        return ($profile->media_metadata[$file]['visibility'] ?? CompanyDocumentVisibility::Public->value)
            === CompanyDocumentVisibility::Public->value;
    }

    public static function asset(int $company, string $file, CompanyMediaType $type, array $metadata = []): array
    {
        return ['id' => $file, 'type' => $type->value, 'url' => self::url($company, $file), ...self::metadata($metadata)];
    }

    public static function assets(Company $company, CompanyProfile $profile): array
    {
        $assets = [];
        foreach ($profile->media ?? [] as $file => $type) {
            if (self::isAttached($company, $profile, $file)) {
                $assets[] = self::asset($company->id, $file, CompanyMediaType::from($type), $profile->media_metadata[$file] ?? []);
            }
        }

        return self::ordered($assets);
    }

    public static function publicGallery(CompanyProfile $profile, string $locale): array
    {
        $assets = [];
        foreach ($profile->media ?? [] as $file => $storedType) {
            $type = CompanyMediaType::tryFrom($storedType);
            if (! $type?->isGallery() || ! self::isPublic($profile, $file)) {
                continue;
            }

            $asset = self::asset($profile->company_id, $file, $type, $profile->media_metadata[$file] ?? []);
            $copy = array_filter($asset['translations'][$locale] ?? [], static fn ($value) => filled($value));
            $assets[] = [
                ...Arr::only($asset, ['id', 'type', 'url', ...array_keys(self::TEXT_LIMITS), 'focal_x', 'focal_y', 'sort_order']),
                ...Arr::only($copy, array_keys(self::TEXT_LIMITS)),
            ];
        }

        return self::ordered($assets);
    }

    public static function officePhotos(CompanyProfile $profile): array
    {
        $photos = $profile->office_photos ?? [];
        foreach ($profile->media ?? [] as $file => $type) {
            if ($type === CompanyMediaType::Office->value && ! self::isPublic($profile, $file)) {
                $photos = array_diff($photos, [self::url($profile->company_id, $file)]);
            }
        }
        foreach (self::publicGallery($profile, config('app.fallback_locale')) as $asset) {
            if ($asset['type'] === CompanyMediaType::Office->value) {
                $photos[] = $asset['url'];
            }
        }

        return array_values(array_unique($photos));
    }

    private static function ordered(array $assets): array
    {
        usort($assets, static fn (array $first, array $second): int => $first['sort_order'] <=> $second['sort_order']);

        return $assets;
    }

    private static function metadata(array $metadata): array
    {
        return [
            ...array_fill_keys(array_keys(self::TEXT_LIMITS), null),
            'visibility' => CompanyDocumentVisibility::Public->value, 'focal_x' => null, 'focal_y' => null,
            'sort_order' => 0, 'location_id' => null, 'department_id' => null, 'translations' => [],
            ...Arr::only($metadata, [...array_keys(self::TEXT_LIMITS), 'visibility', 'focal_x', 'focal_y', 'sort_order', 'location_id', 'department_id', 'translations']),
        ];
    }
}
