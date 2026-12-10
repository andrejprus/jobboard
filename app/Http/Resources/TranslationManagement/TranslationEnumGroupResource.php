<?php

namespace App\Http\Resources\TranslationManagement;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TranslationEnumGroupResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'group' => $this->resource['group'],
            'module' => $this->resource['module'],
            'class' => $this->resource['class'],
            'public' => $this->resource['public'],
            'admin' => $this->resource['admin'],
            'cases' => $this->when(isset($this->resource['cases']), fn (): array => array_map(
                static fn (array $case): array => [
                    'name' => $case['name'],
                    'value' => $case['value'],
                    'translation_key' => $case['translation_key'],
                    'description_key' => $case['description_key'],
                    'color' => $case['color'],
                    'icon' => $case['icon'],
                    'public' => $case['public'],
                    'label' => $case['label'],
                    'description' => $case['description'],
                    'status' => $case['status'],
                    'missing_languages' => $case['missing_languages'],
                    'translated_languages' => $case['translated_languages'],
                    'total_languages' => $case['total_languages'],
                ],
                $this->resource['cases'],
            )),
        ];
    }
}
