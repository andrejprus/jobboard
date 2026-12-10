<?php

namespace App\Http\Resources\TranslationManagement;

use App\Enums\TranslationManagement\TranslationProvider;
use App\Services\TranslationManagement\Providers\MachineProviderManager;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property TranslationProvider $resource */
final class MachineTranslationProviderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $provider = $this->resource;

        return [
            'id' => $provider->value,
            'label_key' => $provider->translationKey(),
            'configured' => app(MachineProviderManager::class)->provider($provider)->configured(),
            'external' => $provider->external(),
            'requires_review' => true,
            'max_batch' => MachineProviderManager::chunkSize(),
            'max_characters' => $provider->external() ? MachineProviderManager::chunkCharacters() : 0,
        ];
    }
}
