<?php

namespace App\Services\Companies;

use App\Enums\Companies\CompanyMediaType;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;

final class CompanyMedia
{
    public const FILE_PATTERN = '[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\.(?:jpg|png|webp)';

    public const MIME_TYPES = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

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
        return match ($profile->media[$file] ?? null) {
            CompanyMediaType::Logo->value => $company->logo === self::url($company->id, $file),
            CompanyMediaType::Cover->value => $profile->cover_url === self::url($company->id, $file),
            CompanyMediaType::Office->value => true,
            default => false,
        };
    }

    public static function asset(int $company, string $file, CompanyMediaType $type): array
    {
        return ['id' => $file, 'type' => $type->value, 'url' => self::url($company, $file)];
    }

    public static function assets(Company $company, CompanyProfile $profile): array
    {
        $assets = [];
        foreach ($profile->media ?? [] as $file => $type) {
            if (self::isAttached($company, $profile, $file)) {
                $assets[] = self::asset($company->id, $file, CompanyMediaType::from($type));
            }
        }

        return $assets;
    }

    public static function officePhotos(CompanyProfile $profile): array
    {
        $photos = $profile->office_photos ?? [];
        foreach ($profile->media ?? [] as $file => $type) {
            if ($type === CompanyMediaType::Office->value) {
                $photos[] = self::url($profile->company_id, $file);
            }
        }

        return array_values(array_unique($photos));
    }
}
