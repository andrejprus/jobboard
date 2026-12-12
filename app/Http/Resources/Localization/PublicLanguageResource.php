<?php

namespace App\Http\Resources\Localization;

use App\Enums\Localization\LocaleDirection;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property-read string $code
 * @property-read string $name
 * @property-read string|null $native_name
 * @property-read string|null $labels
 * @property-read string|null $direction
 * @property-read bool|int $is_default
 */
final class PublicLanguageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $direction = $this->direction ?? ManagedLanguage::direction($this->code);
        $labels = isset($this->labels) ? json_decode($this->labels, true, flags: JSON_THROW_ON_ERROR) : [];

        return [
            'code' => $this->code,
            'name' => $labels[app()->getLocale()] ?? $this->name,
            'native_name' => $this->when(isset($this->native_name), $this->native_name ?? null),
            'is_default' => $this->is_default,
            'direction' => $this->when($direction === LocaleDirection::RightToLeft->value, $direction),
        ];
    }
}
