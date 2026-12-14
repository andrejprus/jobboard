<?php

namespace App\Enums\Jobs;

enum JobDiscoveryKind: string
{
    case Categories = 'categories';
    case Subcategories = 'subcategories';
    case Professions = 'professions';
    case Countries = 'countries';
    case Regions = 'regions';
    case Cities = 'cities';

    public function belongsToGeography(): bool
    {
        return match ($this) {
            self::Countries, self::Regions, self::Cities => true,
            default => false,
        };
    }

    public function pagePath(?int $entry = null): string
    {
        $route = $this->belongsToGeography() ? 'web.discovery.geography' : 'web.discovery.taxonomy';

        return route($route, $entry === null ? [] : ['kind' => $this->value, 'entry' => $entry], absolute: false);
    }

    public function breadcrumbIcon(): string
    {
        return match ($this) {
            self::Categories => 'category',
            self::Subcategories => 'lucide:network',
            self::Professions => 'jobs',
            self::Countries => 'flag',
            self::Regions => 'map',
            self::Cities => 'location',
        };
    }

    public function childKind(): ?self
    {
        return match ($this) {
            self::Categories => self::Subcategories,
            self::Subcategories => self::Professions,
            self::Countries => self::Regions,
            self::Regions => self::Cities,
            default => null,
        };
    }

    public function filter(): string
    {
        return match ($this) {
            self::Categories => 'category_id',
            self::Subcategories => 'subcategory_id',
            self::Professions => 'profession_id',
            self::Countries => 'country_code',
            self::Regions => 'region_id',
            self::Cities => 'city_id',
        };
    }
}
