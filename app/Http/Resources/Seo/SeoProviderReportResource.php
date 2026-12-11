<?php

namespace App\Http\Resources\Seo;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

final class SeoProviderReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $columns = $this->resource['report'] === 'sitemaps'
            ? ['path', 'last_submitted', 'last_downloaded', 'pending', 'provider_state', 'errors', 'warnings']
            : ['value', 'clicks', 'impressions', 'ctr', 'position'];

        $providers = Arr::only($this->resource['providers'], ['google_search_console', 'bing_webmaster']);

        return [
            'report' => $this->resource['report'],
            'providers' => array_map(static fn (array $provider): array => [
                ...Arr::only($provider, ['status', 'start_date', 'end_date']),
                'rows' => array_map(static fn (array $row): array => Arr::only($row, $columns), $provider['rows']),
            ], $providers),
        ];
    }
}
