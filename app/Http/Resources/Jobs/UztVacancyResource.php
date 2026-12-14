<?php

namespace App\Http\Resources\Jobs;

use App\Models\Jobs\UztVacancy;
use App\Services\JobCategories\LpkCode;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;

/** @mixin UztVacancy */
final class UztVacancyResource extends JsonResource
{
    /** @param LengthAwarePaginator<int,UztVacancy>|null $page */
    public static function section(?LengthAwarePaginator $page): array
    {
        return $page?->total() ? ['uzt' => ['total' => $page->total(), 'last_page' => $page->lastPage(),
            'data' => self::collection($page->getCollection())]] : [];
    }

    public function toArray(Request $request): array
    {
        return [
            'filter_labels' => $this->resource->getAttribute('filter_labels') ?? [],
            'number' => $this->number, 'title' => $this->title, 'employer' => $this->employer, 'municipality' => $this->municipality,
            'summary' => $this->summary, 'expires_on' => $this->expires_on, 'lpk' => $this->lpk, 'sodra_k6' => LpkCode::k6($this->lpk),
            'pay' => $this->pay === null ? null : (string) $this->pay, 'pay_basis' => $this->pay_basis, 'currency' => $this->currency,
            'url' => $this->resource->originalUrl(), 'source_url' => UztVacancy::DATASET, 'license_url' => UztVacancy::LICENSE,
        ];
    }
}
