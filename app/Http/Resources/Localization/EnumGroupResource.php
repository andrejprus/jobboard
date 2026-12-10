<?php

namespace App\Http\Resources\Localization;

use App\Enums\Localization\PublicEnumGroup;
use App\Services\Localization\EnumTranslationService;
use BackedEnum;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property PublicEnumGroup $resource */
final class EnumGroupResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $group = $this->resource;
        $translations = app(EnumTranslationService::class);

        return [
            'group' => $group->value,
            'options' => array_map(static fn (BackedEnum $choice): array => [
                'value' => $choice->value,
                'label' => $translations->label($choice),
            ], $group->choices()),
        ];
    }
}
