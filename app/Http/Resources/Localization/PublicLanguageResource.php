<?php

namespace App\Http\Resources\Localization;

use App\Services\Localization\ManagedLanguage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PublicLanguageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $direction = $this->direction ?? ManagedLanguage::direction($this->code);
        $labels = is_string($this->labels) ? json_decode($this->labels, true, flags: JSON_THROW_ON_ERROR) : [];

        return [
            'code' => $this->code,
            'name' => $labels[app()->getLocale()] ?? $this->name,
            'native_name' => $this->when($this->native_name !== null, $this->native_name),
            'is_default' => $this->is_default,
            'direction' => $this->when($direction === 'rtl', $direction),
        ];
    }
}
