<?php

namespace App\Http\Resources\Localization;

use App\Http\Resources\Support\ApiDate;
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
            'native_name' => $this->resource['native_name'],
            'direction' => $this->resource['direction'],
            'fallback_locale' => $this->resource['fallback_locale'],
            'sort_order' => $this->resource['sort_order'],
            'is_required' => $this->resource['is_required'],
            'activated_at' => ApiDate::iso($this->resource['activated_at']),
            'labels' => (object) $this->resource['labels'],
            'translation_percent' => $this->resource['translation_percent'],
            'missing' => $this->resource['missing'],
        ];
    }
}
