<?php

namespace App\Http\Resources\JobCategories;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class OccupationPathResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'category_id' => $this->resource['category_id'],
            'category_name' => $this->resource['category_name'],
            'category_key' => $this->resource['category_key'],
            'subcategory_id' => $this->resource['subcategory_id'],
            'subcategory_name' => $this->resource['subcategory_name'],
            'subcategory_code' => $this->resource['subcategory_code'],
        ];
    }
}
