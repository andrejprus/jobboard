<?php

namespace App\Http\Resources\Jobs;

use App\Http\Resources\Companies\Public\CompanyListResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PublicHomeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...UztVacancyResource::section($this->resource['uzt'] ?? null),
            ...PartnerVacancyResource::section($this->resource['partners'] ?? null),
            'total_jobs' => $this->resource['total_jobs'],
            'total_hiring_companies' => $this->resource['total_hiring_companies'],
            'quick_counts' => $this->resource['quick_counts'],
            'popular_professions' => $this->resource['popular_professions'],
            'latest_jobs' => HomeJobResource::collection($this->resource['latest_jobs']),
            'categories' => $this->resource['categories'],
            'companies' => CompanyListResource::collection($this->resource['companies']),
            'cities' => $this->resource['cities'],
        ];
    }
}
