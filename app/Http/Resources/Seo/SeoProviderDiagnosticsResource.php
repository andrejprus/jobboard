<?php

namespace App\Http\Resources\Seo;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

final class SeoProviderDiagnosticsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $providers = Arr::only($this->resource, ['google_search_console', 'bing_webmaster']);
        foreach ($providers as &$provider) {
            $provider = [
                'status' => $provider['status'],
                'metrics' => is_array($provider['metrics'])
                    ? Arr::only($provider['metrics'], ['start_date', 'end_date', 'clicks', 'impressions', 'ctr', 'position'])
                    : null,
            ];
        }

        return $providers;
    }
}
