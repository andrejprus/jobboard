<?php

namespace App\Http\Resources\TranslationManagement;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class DictionaryTranslationOptionsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'kinds' => $this->resource['kinds'],
            'locales' => array_map(static fn (object $locale): array => [
                'code' => $locale->code, 'name' => $locale->native_name ?? $locale->name, 'is_default' => (bool) $locale->is_default,
            ], $this->resource['locales']),
        ];
    }
}
