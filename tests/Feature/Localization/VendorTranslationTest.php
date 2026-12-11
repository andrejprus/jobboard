<?php

namespace Tests\Feature\Localization;

use App\Enums\Identity\AdminLevel;
use App\Enums\TranslationManagement\TranslationDomain;
use App\Http\Middleware\Localization\UseManagedLanguage;
use App\Models\Localization\TranslationVersion;
use App\Models\Localization\TranslatorGrant;
use App\Models\TranslationManagement\TranslationRevision;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

final class VendorTranslationTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/admin/translation-workspace';

    private const KEY = 'sample-package::messages.greeting';

    private ?string $fixture = null;

    public function test_namespaced_entries_can_be_reviewed_published_and_reset_through_the_workspace(): void
    {
        $this->registerFixture();
        $this->actingAs($this->admin());
        $this->getJson(self::API.'?locale=lt&domain=vendor&group=vendor')->assertOk()
            ->assertJsonPath('data.0.key', self::KEY)
            ->assertJsonPath('data.0.source_text', 'Package hello, :name.')
            ->assertJsonPath('data.0.published_text', 'Vietinis labas, :name.');

        $input = ['locale' => 'lt', 'key' => self::KEY, 'expected_revision' => 0];
        $draft = 'Paskelbtas labas, :name.';
        $this->putJson(self::API.'/drafts', $input + ['text' => $draft])->assertOk()->assertJsonPath('data.status', 'draft');
        $this->assertSame('Vietinis labas, Aistė.', $this->message('lt'));
        foreach (['review' => 1, 'approve' => 2, 'publish' => 3] as $transition => $revision) {
            $this->postJson(self::API.'/'.$transition, [...$input, 'expected_revision' => $revision])->assertOk();
        }
        $this->assertSame('Paskelbtas labas, Aistė.', $this->message('lt'));
        $this->getJson('/api/_tests/vendor-translation', ['Accept-Language' => 'lt'])->assertOk()
            ->assertJsonPath('message', 'Paskelbtas labas, Aistė.');
        $published = $this->getJson('/api/v1/public/translations/lt')->assertOk()->json('data.entries');
        $this->assertArrayNotHasKey(self::KEY, $published);
        $export = $this->getJson(self::API.'/export?locale=lt')->assertOk()->json('data.entries');
        $this->assertSame($draft, $export[self::KEY]);
        $csv = $this->get(self::API.'/exchange/export?locale=lt&group=vendor&format=csv')->assertOk()->getContent();
        $this->assertStringContainsString(self::KEY, $csv);
        $this->assertStringNotContainsString('validation.required', $csv);

        $legacy = $this->getJson('/api/v1/admin/translations/lt')->assertOk()->json('data.entries');
        $this->assertArrayNotHasKey(self::KEY, $legacy);
        $this->putJson('/api/v1/admin/translations/lt', ['entries' => ['navigation.login' => 'Prisijungti']])->assertOk();
        $this->putJson('/api/v1/admin/translations/lt', ['entries' => ['navigation.logout' => 'Atsijungti']])->assertOk();
        $this->assertSame(
            ['navigation.logout' => 'Atsijungti'],
            $this->getJson('/api/v1/admin/translations/lt')->assertOk()->json('data.entries'),
        );
        $this->assertSame('Paskelbtas labas, Aistė.', $this->message('lt'));

        $this->postJson(self::API.'/restore', [...$input, 'expected_revision' => 4, 'restore_revision' => 1])->assertOk()
            ->assertJsonPath('data.status', 'draft');
        $this->assertSame('Paskelbtas labas, Aistė.', $this->message('lt'));
        $this->postJson(self::API.'/reset', [...$input, 'expected_revision' => 5])->assertOk();
        $this->assertSame('Vietinis labas, Aistė.', $this->message('lt'));
        $this->getJson('/api/_tests/vendor-translation', ['Accept-Language' => 'lt'])->assertOk()
            ->assertJsonPath('message', 'Vietinis labas, Aistė.');
    }

    public function test_a_base_file_for_the_exact_locale_wins_over_a_published_fallback(): void
    {
        $this->registerFixture();
        TranslationVersion::query()->insert([
            'locale' => 'en', 'version' => 1,
            'entries' => json_encode([self::KEY => 'Published English hello, :name.'], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
        $this->assertSame('Vietinis labas, Aistė.', $this->message('lt'));
        $this->assertSame('Published English hello, Aistė.', $this->message('fr'));
    }

    public function test_unknown_packages_groups_and_keys_cannot_receive_managed_overrides(): void
    {
        $this->registerFixture();
        $this->actingAs($this->admin());
        foreach (['unused-package::messages.greeting', 'sample-package::unlisted.greeting', 'sample-package::messages.unknown'] as $key) {
            $this->putJson(self::API.'/drafts', [
                'locale' => 'lt', 'key' => $key, 'expected_revision' => 0, 'text' => 'Hidden greeting, :name.',
            ])->assertUnprocessable()->assertJsonValidationErrors('key');
        }
        $this->putJson('/api/v1/admin/translations/lt', ['entries' => [self::KEY => 'Directly imported, :name.']])
            ->assertUnprocessable();
        TranslationVersion::query()->insert([
            'locale' => 'lt', 'version' => 1,
            'entries' => json_encode(['unused-package::messages.greeting' => 'Hidden greeting, :name.'], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
        $this->assertSame('Paketo labas, Aistė.', $this->message('lt', 'unused-package::messages.greeting'));
        $this->assertDatabaseCount(TranslationRevision::class, 0);
    }

    public function test_vendor_entries_respect_translator_locale_and_domain_grants(): void
    {
        $this->registerFixture();
        $translator = $this->admin(AdminLevel::Translator);
        TranslatorGrant::query()->insert([
            'user_id' => $translator->id,
            'locales' => json_encode(['lt'], JSON_THROW_ON_ERROR),
            'domains' => json_encode([TranslationDomain::Frontend->value], JSON_THROW_ON_ERROR),
        ]);
        $this->actingAs($translator)->getJson(self::API.'?locale=lt&domain=vendor')->assertForbidden();
        $input = ['locale' => 'lt', 'key' => self::KEY, 'expected_revision' => 0, 'text' => 'Labas, :name.'];
        $this->putJson(self::API.'/drafts', $input)->assertForbidden();

        TranslatorGrant::query()->where('user_id', $translator->id)->update([
            'domains' => json_encode([TranslationDomain::Vendor->value], JSON_THROW_ON_ERROR),
        ]);
        $this->getJson(self::API.'?locale=lt&domain=vendor')->assertOk()->assertJsonPath('data.0.key', self::KEY);
        $this->putJson(self::API.'/drafts', [...$input, 'locale' => 'en'])->assertForbidden();
        $this->putJson(self::API.'/drafts', $input)->assertOk();
        $this->postJson(self::API.'/publish', [...$input, 'expected_revision' => 1])->assertForbidden();
    }

    protected function tearDown(): void
    {
        if ($this->fixture !== null) {
            File::deleteDirectory($this->fixture);
        }
        parent::tearDown();
    }

    private function registerFixture(): void
    {
        $this->fixture = sys_get_temp_dir().'/jobboard-vendor-locales-'.Str::uuid();
        $package = $this->fixture.'/package';
        $overrides = $this->fixture.'/lang';
        foreach ([$package.'/en', $package.'/lt', $overrides.'/vendor/sample-package/lt'] as $directory) {
            File::ensureDirectoryExists($directory);
        }
        File::put($package.'/en/messages.php', '<?php return ["greeting" => "Package hello, :name."];');
        File::put($package.'/lt/messages.php', '<?php return ["greeting" => "Paketo labas, :name."];');
        File::put($package.'/en/unlisted.php', '<?php return ["greeting" => "Ignored hello, :name."];');
        File::put($overrides.'/vendor/sample-package/lt/messages.php', '<?php return ["greeting" => "Vietinis labas, :name."];');
        Lang::addNamespace('sample-package', $package);
        Lang::addNamespace('unused-package', $package);
        Lang::getLoader()->addPath($overrides);
        config(['translation-namespaces' => ['sample-package' => ['messages']]]);
        Route::get('/api/_tests/vendor-translation', static fn () => ['message' => __(self::KEY, ['name' => 'Aistė'])])
            ->middleware(UseManagedLanguage::class);
    }

    private function message(string $locale, string $key = self::KEY): string
    {
        return app(ManagedLanguage::class)->translatorFor($locale)->get($key, ['name' => 'Aistė']);
    }
}
