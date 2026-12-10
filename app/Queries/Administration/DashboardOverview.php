<?php

namespace App\Queries\Administration;

use App\Enums\Analytics\DashboardPeriod;
use App\Queries\Analytics\DashboardStatistics;
use App\Services\JobCategories\ReferenceCatalog;
use App\Services\SystemHealth\SystemHealth;
use Illuminate\Support\Facades\DB;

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
                    'id' => $item->id,
                    'name' => ReferenceCatalog::label($item, $locale, $fallbackLocale),
                ]),
            'companies' => DB::table('companies')->orderBy('name')->limit(500)->get(['id', 'name']),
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
