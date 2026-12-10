<?php

namespace App\Http\Resources\Localization;

use App\Services\Localization\ManagedLanguage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PublicLanguageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $direction = ManagedLanguage::direction($this->code);

        return [
            'code' => $this->code,
            'name' => $this->name,
            'is_default' => $this->is_default,
            'direction' => $this->when($direction === 'rtl', $direction),
        ];
    }
}
