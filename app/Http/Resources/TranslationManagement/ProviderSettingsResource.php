<?php

namespace App\Http\Resources\TranslationManagement;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property array{provider: string, storage_ready: bool, enabled: bool, configured: bool, uses_environment: bool, has_stored_key: bool, environment_configured: bool, managed: bool} $resource */
final class ProviderSettingsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'provider' => $this->resource['provider'],
            'storage_ready' => $this->resource['storage_ready'],
            'enabled' => $this->resource['enabled'],
            'configured' => $this->resource['configured'],
            'uses_environment' => $this->resource['uses_environment'],
            'has_stored_key' => $this->resource['has_stored_key'],
            'environment_configured' => $this->resource['environment_configured'],
            'managed' => $this->resource['managed'],
        ];
    }
}
