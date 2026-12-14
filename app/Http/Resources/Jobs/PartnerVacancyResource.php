<?php

namespace App\Http\Resources\Jobs;

use App\Models\Jobs\PartnerVacancy;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;

/** @mixin PartnerVacancy */
final class PartnerVacancyResource extends JsonResource
{
    /** @param LengthAwarePaginator<int,PartnerVacancy>|null $page */
    public static function section(?LengthAwarePaginator $page): array
    {
        return $page?->total() ? ['partners' => ['total' => $page->total(), 'last_page' => $page->lastPage(),
            'data' => self::collection($page->getCollection())]] : [];
    }

    public function toArray(Request $request): array
    {
        return [
            'filter_labels' => $this->resource->getAttribute('filter_labels') ?? [],
            'number' => $this->number, 'country' => $this->feed->value,
            'title' => $this->title, 'employer' => $this->employer, 'location' => $this->location,
            'country_id' => $this->country_id,
            'region_id' => $this->region_id,
            'city_id' => $this->city_id,
            'category_id' => $this->category_id,
            'subcategory_id' => $this->subcategory_id,
            'profession_id' => $this->profession_id,
            'category' => $this->category, 'expires_on' => $this->expires_on,
            'pay_min' => $this->pay_min !== null ? (string) $this->pay_min : null,
            'pay_max' => $this->pay_max !== null ? (string) $this->pay_max : null,
            'source_url' => $this->feed->dataset(), 'url' => $this->feed->url($this->original_id),
        ];
    }
}
