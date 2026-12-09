<?php

namespace App\Http\Resources\Companies;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CompanyWriteResource extends JsonResource
{
    private const COMPANY_WRITE_RESPONSE_FIELDS = [
        'id', 'user_id', 'name', 'slug', 'description', 'logo', 'website', 'verified_at', 'created_at', 'updated_at',
    ];

    public function toArray(Request $request): array
    {
        return array_intersect_key($this->resource->attributesToArray(), array_flip(self::COMPANY_WRITE_RESPONSE_FIELDS));
    }
}
