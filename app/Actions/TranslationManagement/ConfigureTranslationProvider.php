<?php

namespace App\Actions\TranslationManagement;

use App\Enums\TranslationManagement\TranslationProvider;
use App\Exceptions\ApiProblem;
use App\Models\TranslationManagement\TranslationProviderCredential;
use App\Services\Audit\AuditLogger;
use App\Services\TranslationManagement\Providers\ProviderCredentialStore;
use Illuminate\Contracts\Encryption\EncryptException;
use Illuminate\Encryption\MissingAppKeyException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final readonly class ConfigureTranslationProvider
{
    public function __construct(private ProviderCredentialStore $credentials, private AuditLogger $audit) {}

    public function update(TranslationProvider $provider, bool $enabled, #[\SensitiveParameter] ?string $key): void
    {
        $this->ensureStorage();
        DB::transaction(function () use ($provider, $enabled, $key): void {
            $stored = $this->credentials->find($provider, forUpdate: true);
            if ($enabled && $key === null && $this->credentials->resolve($provider, $stored) === null) {
                throw ValidationException::withMessages(['password' => __('translations.errors.provider_credential_required')]);
            }
            $stored ??= $this->newCredential($provider);
            $stored->enabled = $enabled;
            if ($key !== null) {
                try {
                    /** @throws EncryptException|MissingAppKeyException The encrypted Eloquent cast uses the application encrypter. */
                    $stored->secret = $key;
                } catch (EncryptException|MissingAppKeyException) {
                    throw ApiProblem::translated(Response::HTTP_SERVICE_UNAVAILABLE, 'translations.errors.provider_storage_unavailable');
                }
                $stored->uses_environment = false;
            }
            $stored->save();
            $this->audit->record('translation_provider.updated', $stored, ['provider' => $provider->value, 'enabled' => $enabled]);
        }, 3);
    }

    public function remove(TranslationProvider $provider): void
    {
        $this->ensureStorage();
        DB::transaction(function () use ($provider): void {
            $stored = $this->credentials->find($provider, forUpdate: true) ?? $this->newCredential($provider);
            $stored->enabled = false;
            $stored->uses_environment = false;
            $stored->secret = null;
            $stored->save();
            $this->audit->record('translation_provider.credential_removed', $stored, ['provider' => $provider->value]);
        }, 3);
    }

    public function restoreEnvironment(TranslationProvider $provider): void
    {
        $this->ensureStorage();
        DB::transaction(function () use ($provider): void {
            $this->credentials->find($provider, forUpdate: true)?->delete();
            $this->audit->record('translation_provider.environment_restored', null, ['provider' => $provider->value]);
        }, 3);
    }

    private function ensureStorage(): void
    {
        ApiProblem::unless($this->credentials->storageReady(), Response::HTTP_SERVICE_UNAVAILABLE, 'translations.errors.provider_storage_unavailable');
    }

    private function newCredential(TranslationProvider $provider): TranslationProviderCredential
    {
        $credential = new TranslationProviderCredential;
        $credential->provider = $provider;
        $credential->uses_environment = true;

        return $credential;
    }
}
