<?php

namespace App\Http\Controllers\TranslationManagement;

use App\Actions\TranslationManagement\ConfigureTranslationProvider;
use App\Enums\TranslationManagement\TranslationProvider;
use App\Http\Requests\TranslationManagement\ProviderSettingsRequest;
use App\Http\Resources\TranslationManagement\ProviderSettingsResource;
use App\Services\TranslationManagement\Providers\ProviderCredentialStore;
use Illuminate\Http\JsonResponse;

final readonly class ProviderSettingsController
{
    public function __construct(private ProviderCredentialStore $credentials) {}

    public function show(): JsonResponse
    {
        return (new ProviderSettingsResource($this->credentials->status(TranslationProvider::DeepL)))
            ->response()->header('Cache-Control', 'private, no-store');
    }

    public function update(ProviderSettingsRequest $request, ConfigureTranslationProvider $action): JsonResponse
    {
        $action->update(TranslationProvider::DeepL, $request->safe()->boolean('enabled'), $request->validated('password'));

        return $this->show();
    }

    public function remove(ConfigureTranslationProvider $action): JsonResponse
    {
        $action->remove(TranslationProvider::DeepL);

        return $this->show();
    }

    public function restoreEnvironment(ConfigureTranslationProvider $action): JsonResponse
    {
        $action->restoreEnvironment(TranslationProvider::DeepL);

        return $this->show();
    }
}
