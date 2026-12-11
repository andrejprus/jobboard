<?php

namespace Tests\Feature\Settings;

use App\Enums\Identity\AdminLevel;
use App\Models\Audit\AuditLog;
use App\Models\Settings\JobDetailSection;
use App\Models\Users\User;
use App\Support\Settings\SystemSeedCatalog;
use Database\Seeders\JobDetailSectionsSeeder;
use Database\Seeders\SystemLanguagesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class JobDetailSectionsTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = '/api/v1/admin/page-sections/job-details';

    private const PUBLIC_CONFIG = '/api/v1/config/pages/job-details';

    private const DEFAULTS = [
        'responsibilities', 'requirements', 'preferred', 'certificates', 'skills', 'education', 'languages',
        'conditions', 'benefits', 'schedule', 'work-format', 'location', 'hiring-process', 'contacts', 'company',
    ];

    public function test_a_legacy_installation_serves_historical_defaults_before_seeding(): void
    {
        $this->getJson(self::PUBLIC_CONFIG)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['data' => ['sections' => self::DEFAULTS]]);

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->getJson(self::ADMIN)->assertOk()
            ->assertExactJson(['data' => ['revision' => 0, 'sections' => $this->defaults()]]);
    }

    public function test_only_admins_with_settings_ability_can_read_or_write_the_editor(): void
    {
        $payload = ['revision' => 0, 'sections' => $this->defaults()];
        $this->getJson(self::ADMIN)->assertUnauthorized();
        $this->patchJson(self::ADMIN, $payload)->assertUnauthorized();

        foreach ([User::factory()->employer()->create(), User::factory()->admin(AdminLevel::Analyst)->create()] as $user) {
            Sanctum::actingAs($user);
            $this->getJson(self::ADMIN)->assertForbidden();
            $this->patchJson(self::ADMIN, $payload)->assertForbidden();
        }

        $this->assertDatabaseCount(JobDetailSection::class, 0);
    }

    public function test_publication_is_atomic_versioned_audited_and_survives_system_seeding(): void
    {
        $this->seed(JobDetailSectionsSeeder::class);
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($admin);

        $sections = array_reverse($this->defaults());
        $sections[0]['visible'] = false;
        $published = ['revision' => 1, 'sections' => $sections];
        $this->patchJson(self::ADMIN, ['revision' => 0, 'sections' => $sections])->assertOk()
            ->assertExactJson(['data' => $published]);

        $this->patchJson(self::ADMIN, ['revision' => 0, 'sections' => $this->defaults()])
            ->assertConflict()->assertHeader('X-Error-Code', 'conflict');
        $this->patchJson(self::ADMIN, $published)->assertOk()->assertExactJson(['data' => $published]);

        $this->seed(JobDetailSectionsSeeder::class);
        $this->assertDatabaseCount(JobDetailSection::class, 1);
        $this->getJson(self::ADMIN)->assertOk()->assertExactJson(['data' => $published]);
        $this->getJson(self::PUBLIC_CONFIG)->assertOk()->assertExactJson([
            'data' => ['sections' => array_slice(array_reverse(self::DEFAULTS), 1)],
        ]);
        $event = AuditLog::query()->where('action', 'platform.job_detail_sections_updated')->sole();
        $this->assertSame($admin->id, $event->actor_id);
        $this->assertSame($this->defaults(), $event->meta['before']);
        $this->assertSame($sections, $event->meta['after']);
        $this->assertSame(1, $event->meta['revision']);
    }

    public function test_a_new_seeded_section_is_appended_without_reordering_or_enabling_existing_sections(): void
    {
        $this->seed(JobDetailSectionsSeeder::class);
        $sections = array_reverse($this->defaults());
        $sections[0]['visible'] = false;
        $missing = array_pop($sections);
        $row = JobDetailSection::query()->findOrFail(JobDetailSection::PAGE);
        $row->update(['revision' => 7, 'sections' => $sections]);

        $this->seed(JobDetailSectionsSeeder::class);
        $this->seed(JobDetailSectionsSeeder::class);

        $row->refresh();
        $this->assertSame([...$sections, $missing], $row->getAttribute('sections'));
        $this->assertSame(8, $row->revision);
        $this->getJson(self::PUBLIC_CONFIG)->assertOk()->assertExactJson([
            'data' => ['sections' => array_slice(array_reverse(self::DEFAULTS), 1)],
        ]);
    }

    public function test_every_optional_section_can_be_hidden_on_an_unseeded_installation(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $sections = array_map(fn (string $key): array => ['key' => $key, 'visible' => false], self::DEFAULTS);

        $this->patchJson(self::ADMIN, ['revision' => 0, 'sections' => $sections])->assertOk()
            ->assertExactJson(['data' => ['revision' => 1, 'sections' => $sections]]);
        $this->getJson(self::PUBLIC_CONFIG)->assertOk()->assertExactJson(['data' => ['sections' => []]]);
    }

    public function test_unregistered_components_fixed_sections_and_malformed_lists_are_rejected(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $payload = ['revision' => 0, 'sections' => $this->defaults()];
        $this->patchJson(self::ADMIN, ['sections' => $this->defaults()])->assertUnprocessable()
            ->assertJsonValidationErrors('revision');
        $this->patchJson(self::ADMIN, [...$payload, 'sections' => array_slice($this->defaults(), 1)])->assertUnprocessable()
            ->assertJsonValidationErrors('sections');
        $this->patchJson(self::ADMIN, [...$payload, 'sections' => [...$this->defaults(), $this->defaults()[0]]])
            ->assertUnprocessable()->assertJsonValidationErrors('sections');
        $this->patchJson(self::ADMIN, [...$payload, 'sections' => array_combine(self::DEFAULTS, $this->defaults())])
            ->assertUnprocessable()->assertJsonValidationErrors('sections');
        $this->patchJson(self::ADMIN, [...$payload, 'component' => '../../public/JobApplicationDialog.vue'])
            ->assertUnprocessable()->assertJsonValidationErrors('component');

        $invalidEntries = [
            ['key' => 'description', 'visible' => false],
            ['key' => 'application', 'visible' => false],
            ['key' => '../../public/NotFoundView.vue', 'visible' => true],
            ['key' => self::DEFAULTS[1], 'visible' => true],
            ['key' => self::DEFAULTS[0], 'visible' => 'true'],
            ['key' => self::DEFAULTS[0], 'visible' => 0],
            ['key' => self::DEFAULTS[0], 'visible' => true, 'component' => 'Unregistered.vue'],
        ];
        foreach ($invalidEntries as $entry) {
            $sections = $this->defaults();
            $sections[0] = $entry;
            $this->patchJson(self::ADMIN, [...$payload, 'sections' => $sections])->assertUnprocessable();
        }

        $this->getJson(self::PUBLIC_CONFIG)->assertOk()->assertExactJson(['data' => ['sections' => self::DEFAULTS]]);
        $this->assertDatabaseCount(JobDetailSection::class, 0);
        $this->assertDatabaseCount(AuditLog::class, 0);
    }

    public function test_settings_editor_copy_is_served_to_vue_in_every_system_locale(): void
    {
        $this->seed(SystemLanguagesSeeder::class);
        $keys = ['title', 'description', 'company', 'restore', 'published', 'fields.sections', 'fields.section'];

        foreach (array_keys(SystemSeedCatalog::languages()['locales']) as $locale) {
            $entries = $this->getJson('/api/v1/public/translations/'.$locale.'?groups[]=platform_sections')
                ->assertOk()->json('data.entries');
            foreach ($keys as $key) {
                $translationKey = 'platform_sections.'.$key;
                $this->assertArrayHasKey($translationKey, $entries);
                $this->assertSame(__($translationKey, locale: $locale), $entries[$translationKey]);
            }
        }
    }

    private function defaults(): array
    {
        return array_map(fn (string $key): array => ['key' => $key, 'visible' => true], self::DEFAULTS);
    }
}
