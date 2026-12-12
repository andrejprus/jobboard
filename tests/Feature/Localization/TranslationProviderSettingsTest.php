<?php

namespace Tests\Feature\Localization;

use App\Enums\Identity\AdminLevel;
use App\Models\Audit\AuditLog;
use App\Models\TranslationManagement\TranslationProviderCredential;
use App\Services\TranslationManagement\Providers\DeepLProvider;
use App\Services\TranslationManagement\TranslationCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class TranslationProviderSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/admin/translation-workspace/provider-settings/deepl';

    private const ENVIRONMENT_KEY = 'synthetic-server-token:fx';

    private const STORED_KEY = 'synthetic-admin-token:fx';

    private const REPLACEMENT_KEY = 'synthetic-replacement-token:fx';

    public function test_only_provider_managers_can_read_or_change_settings(): void
    {
        Http::fake();
        $this->getJson(self::API)->assertUnauthorized();
        $this->actingAs($this->admin(AdminLevel::TranslationManager));
        $this->getJson(self::API)->assertForbidden();
        $this->putJson(self::API, ['enabled' => true, 'password' => self::STORED_KEY])->assertForbidden();
        $this->deleteJson(self::API)->assertForbidden();
        $this->postJson(self::API.'/restore-environment')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_stored_key_is_encrypted_and_replaced_without_being_returned_or_used_by_settings(): void
    {
        config()->set('translation-providers.deepl.key', self::ENVIRONMENT_KEY);
        Http::fake();
        $this->actingAs($this->admin());
        $this->getJson(self::API)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.provider', 'deepl')->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.uses_environment', true)->assertDontSee(self::ENVIRONMENT_KEY, false);
        $this->putJson(self::API, ['enabled' => true, 'password' => self::STORED_KEY])
            ->assertOk()->assertJsonPath('data.has_stored_key', true)->assertJsonPath('data.uses_environment', false)
            ->assertJsonPath('data.configured', true)->assertDontSee(self::STORED_KEY, false);

        $ciphertext = TranslationProviderCredential::query()->first(['secret'])?->getRawOriginal('secret');
        $this->assertIsString($ciphertext);
        $this->assertStringNotContainsString(self::STORED_KEY, $ciphertext);
        $this->assertSame(self::STORED_KEY, Crypt::decryptString($ciphertext));
        $this->assertArrayNotHasKey('secret', TranslationProviderCredential::query()->sole()->toArray());

        $this->putJson(self::API, ['enabled' => false])->assertOk()->assertJsonPath('data.enabled', false)
            ->assertJsonPath('data.configured', true)->assertDontSee(self::STORED_KEY, false);
        $this->assertSame($ciphertext, TranslationProviderCredential::query()->first(['secret'])?->getRawOriginal('secret'));
        $this->assertFalse(app(DeepLProvider::class)->configured());
        $this->putJson(self::API, ['enabled' => true, 'password' => self::REPLACEMENT_KEY])->assertOk()
            ->assertDontSee(self::REPLACEMENT_KEY, false);
        $this->assertSame(self::REPLACEMENT_KEY, Crypt::decryptString(TranslationProviderCredential::query()->first(['secret'])?->getRawOriginal('secret')));
        $this->getJson(self::API)->assertOk()->assertJsonMissingPath('data.secret')->assertJsonMissingPath('data.password')
            ->assertDontSee(self::REPLACEMENT_KEY, false)->assertDontSee(self::ENVIRONMENT_KEY, false);
        $audit = AuditLog::query()->where('action', 'translation_provider.updated')->pluck('meta');
        $this->assertNotEmpty($audit);
        $this->assertStringNotContainsString(self::STORED_KEY, $audit->implode(''));
        $this->assertStringNotContainsString(self::REPLACEMENT_KEY, $audit->implode(''));
        Http::assertNothingSent();
    }

    public function test_removing_key_disables_provider_until_environment_is_explicitly_restored(): void
    {
        config()->set('translation-providers.deepl.key', self::ENVIRONMENT_KEY);
        Http::fake();
        $this->actingAs($this->admin());
        $this->putJson(self::API, ['enabled' => true, 'password' => self::STORED_KEY])->assertOk();
        $this->deleteJson(self::API)->assertOk()->assertJsonPath('data.enabled', false)
            ->assertJsonPath('data.has_stored_key', false)->assertJsonPath('data.uses_environment', false)
            ->assertJsonPath('data.configured', false)->assertDontSee(self::ENVIRONMENT_KEY, false);
        $this->assertNull(TranslationProviderCredential::query()->first(['secret'])?->getRawOriginal('secret'));
        $this->putJson(self::API, ['enabled' => true])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertFalse(app(DeepLProvider::class)->configured());
        $this->postJson(self::API.'/restore-environment')->assertOk()->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.configured', true)->assertJsonPath('data.uses_environment', true)
            ->assertDontSee(self::ENVIRONMENT_KEY, false);
        $this->assertDatabaseCount(TranslationProviderCredential::class, 0);
        Http::assertNothingSent();
    }

    public function test_provider_uses_saved_credential_and_the_environment_fallback_before_migration(): void
    {
        $actor = $this->admin();
        config()->set('translation-providers.deepl.key', self::ENVIRONMENT_KEY);
        Http::preventStrayRequests();
        Http::fake(['api-free.deepl.com/v2/translate' => Http::response(['translations' => [['text' => '<t>Darbo skelbimai</t>']]])]);
        $this->actingAs($actor)->putJson(self::API, ['enabled' => true, 'password' => self::STORED_KEY])->assertOk();
        Http::assertNothingSent();

        $catalog = app(TranslationCatalog::class);
        $definition = $catalog->definition('navigation.public.jobs');
        $this->assertNotNull($definition);
        $provider = app(DeepLProvider::class);
        $provider->translate($actor, 'lt', ['navigation.public.jobs' => $definition]);
        Http::assertSent(static fn (Request $request): bool => $request->hasHeader('Authorization', 'DeepL-Auth-Key '.self::STORED_KEY));

        Schema::drop((new TranslationProviderCredential)->getTable());
        $this->assertTrue($provider->configured());
        $this->getJson(self::API)->assertOk()->assertJsonPath('data.storage_ready', false)
            ->assertJsonPath('data.enabled', true)->assertJsonPath('data.uses_environment', true);
        $this->putJson(self::API, ['enabled' => false])->assertServiceUnavailable();
        $provider->translate($actor, 'lt', ['navigation.public.jobs' => $definition]);
        Http::assertSent(static fn (Request $request): bool => $request->hasHeader('Authorization', 'DeepL-Auth-Key '.self::ENVIRONMENT_KEY));
        Http::assertSentCount(2);
    }

    public function test_invalid_or_unreadable_credentials_are_never_returned(): void
    {
        config()->set('translation-providers.deepl.key', self::ENVIRONMENT_KEY);
        Http::fake();
        $this->actingAs($this->admin());
        $this->putJson(self::API, ['enabled' => true, 'password' => "\nsensitive-fixture-invalid"])
            ->assertUnprocessable()->assertJsonValidationErrors('password')->assertDontSee('sensitive-fixture-invalid', false);
        $this->putJson(self::API, ['enabled' => true, 'password' => self::STORED_KEY])->assertOk();
        TranslationProviderCredential::query()->update(['secret' => 'unreadable-fixture']);
        $this->getJson(self::API)->assertOk()->assertJsonPath('data.configured', false)
            ->assertJsonPath('data.has_stored_key', true)->assertDontSee('unreadable-fixture', false);
        $this->assertFalse(app(DeepLProvider::class)->configured());
        Http::assertNothingSent();
    }

    public function test_provider_rejects_output_containing_its_credentials(): void
    {
        config()->set('translation-providers.deepl.key', self::ENVIRONMENT_KEY);
        Http::preventStrayRequests();
        Http::fake(['api-free.deepl.com/v2/translate' => Http::response([
            'translations' => [['text' => '<t>'.self::ENVIRONMENT_KEY.'</t>']],
        ])]);
        $key = 'navigation.public.jobs';
        $definition = app(TranslationCatalog::class)->definition($key);
        $this->assertNotNull($definition);
        $result = app(DeepLProvider::class)->translate($this->admin(), 'lt', [$key => $definition])->results[$key];

        $this->assertNull($result->text);
        $this->assertSame('invalid_output', $result->code);
    }
}
