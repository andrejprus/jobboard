<?php

namespace App\Queries\Administration;

use App\Enums\Analytics\DashboardPeriod;
use App\Models\Companies\Company;
use App\Queries\Analytics\DashboardStatistics;
use App\Services\JobCategories\ReferenceCatalog;
use App\Services\SystemHealth\SystemHealth;

final class DashboardOverview
{
    public function __construct(
        private readonly DashboardStatistics $statistics,
        private readonly ReferenceCatalog $catalog,
        private readonly SystemHealth $health,
    ) {}

    public function filters(): array
    {
        $locale = app()->getLocale();
        $fallbackLocale = app('translator')->getFallback();

        return [
            'categories' => $this->catalog->entries('categories')->limit(500)->get()
                ->map(fn ($item) => [
                    'id' => $item->getKey(),
                    'name' => ReferenceCatalog::label(ReferenceCatalog::present($item, 'categories'), $locale, $fallbackLocale),
                ]),
            'companies' => Company::query()->orderBy('name')->limit(500)->get(['id', 'name']),
        ];
    }

    public function read(array $filters, array $location, bool $includeTechnical): array
    {
        $data = $this->statistics->read($filters, $location);

        if ($includeTechnical) {
            $technical = $this->health->read(DashboardPeriod::from($filters['period'] ?? DashboardPeriod::All->value));
            $data['technical'] = [
                'database' => $technical['database'],
                'storage' => $technical['storage'],
                'api_requests' => $technical['api']['requests'],
                'error_requests' => $technical['api']['error_requests'],
            ];
        }

        return $data;
    }
}
