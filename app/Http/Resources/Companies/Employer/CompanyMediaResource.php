<?php

namespace App\Http\Resources\Companies\Employer;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CompanyMediaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
