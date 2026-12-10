<?php

namespace App\Services\TranslationManagement\Providers;

use App\Enums\TranslationManagement\TranslationProvider;
use App\Models\TranslationManagement\TranslationProviderCredential;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\MissingAppKeyException;
use Illuminate\Support\Facades\Schema;

final class ProviderCredentialStore
{
    public const MAX_KEY_LENGTH = 512;

    public const KEY_PATTERN = '/\A[\x21-\x7e]+\z/D';

    public function storageReady(): bool
    {
        return Schema::hasTable((new TranslationProviderCredential)->getTable());
    }

    /** @return array{provider: string, storage_ready: bool, enabled: bool, configured: bool, uses_environment: bool, has_stored_key: bool, environment_configured: bool, managed: bool} */
    public function status(TranslationProvider $provider): array
    {
        $ready = $this->storageReady();
        $stored = $ready ? $this->find($provider) : null;
        $environment = $this->environmentKey($provider);

        return [
            'provider' => $provider->value,
            'storage_ready' => $ready,
            'enabled' => $stored->enabled ?? ($environment !== null),
            'configured' => $this->resolve($provider, $stored) !== null,
            'uses_environment' => $stored->uses_environment ?? true,
            'has_stored_key' => $stored?->getRawOriginal('secret') !== null,
            'environment_configured' => $environment !== null,
            'managed' => $stored !== null,
        ];
    }

    public function activeKey(TranslationProvider $provider): ?string
    {
        $stored = $this->storageReady() ? $this->find($provider) : null;

        return $stored?->enabled === false ? null : $this->resolve($provider, $stored);
    }

    public function find(TranslationProvider $provider, bool $forUpdate = false): ?TranslationProviderCredential
    {
        $query = TranslationProviderCredential::query()->where('provider', $provider->value);

        return ($forUpdate ? $query->lockForUpdate() : $query)->first();
    }

    public function resolve(TranslationProvider $provider, ?TranslationProviderCredential $stored): ?string
    {
        if ($stored === null || $stored->uses_environment) {
            return $this->environmentKey($provider);
        }
        try {
            return $this->validKey($stored->secret);
        } catch (DecryptException|MissingAppKeyException) {
            return null;
        }
    }

    private function environmentKey(TranslationProvider $provider): ?string
    {
        if (! $provider->external()) {
            return null;
        }
        $key = config('translation-providers.'.$provider->value.'.key');

        return is_string($key) ? $this->validKey(trim($key)) : null;
    }

    private function validKey(#[\SensitiveParameter] ?string $key): ?string
    {
        return $key !== null && strlen($key) <= self::MAX_KEY_LENGTH && preg_match(self::KEY_PATTERN, $key) === 1 ? $key : null;
    }
}
