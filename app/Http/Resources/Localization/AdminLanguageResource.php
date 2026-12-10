<?php

namespace App\Http\Resources\Localization;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class AdminLanguageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->resource['code'],
            'name' => $this->resource['name'],
            'active' => $this->resource['active'],
            'is_default' => $this->resource['is_default'],
            'translation_percent' => $this->resource['translation_percent'],
            'missing' => $this->resource['missing'],
        ];
    }
}
