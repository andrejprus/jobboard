<?php

namespace App\Http\Resources\Geography;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

abstract class LocationResource extends JsonResource
{
    protected function fields(Request $request): array
    {
        $locale = $request->input('locale');
        $locale = is_string($locale) ? $locale : app()->getLocale();
        $labels = $this->labels ?? [];
        $name = $labels[$locale] ?? $labels[explode('-', $locale)[0]] ?? $this->name;

        return [
            'id' => $this->id,
            'name' => $name,
            'canonical_name' => $this->name,
            'label' => $name,
            'native_name' => $this->native_name,
            'slug' => $this->slug,
            'is_active' => (bool) $this->is_active,
            'sort_order' => $this->sort_order,
            'labels' => (object) $labels,
            'alternate_names' => $this->alternate_names ?? [],
        ];
    }
}
