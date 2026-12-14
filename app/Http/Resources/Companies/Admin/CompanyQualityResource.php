<?php

namespace App\Http\Resources\Companies\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CompanyQualityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'checked_at' => $this->resource['checked_at'],
            'companies' => $this->resource['coverage']['companies'],
            'with_profile' => $this->resource['coverage']['with_profile'],
            'with_logo' => $this->resource['coverage']['with_logo'],
            'issues' => $this->resource['issues'],
        ];
    }
}
