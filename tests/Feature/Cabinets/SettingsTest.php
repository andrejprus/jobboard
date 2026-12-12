<?php

namespace Tests\Feature\Cabinets;

use App\Enums\Identity\AdminLevel;
use App\Enums\Identity\Cabinet;
use App\Models\Audit\AuditLog;
use App\Models\Settings\PlatformSetting;
use App\Models\Settings\UserSetting;
use App\Models\Users\User;
use Database\Seeders\PlatformUiSettingsSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private const DEFAULT_HEADER = ['home', 'jobs', 'locations', 'companies', 'about', 'contact'];

    private const DEFAULT_HEADER_ICONS = ['home' => 'home', 'jobs' => 'jobs', 'locations' => 'location', 'companies' => 'companies', 'about' => 'info', 'contact' => 'email'];

    private const DEFAULT_JOB_ACTIONS = [
        'hide_clear' => [], 'enable_copy' => [], 'enable_reset' => [],
        'variant' => 'ghost', 'clear_icon' => 'close', 'copy_first' => false, 'overrides' => [],
    ];

    private const DEFAULT_UI = [
        'ui_density' => 'compact',
        'ui_card_radius' => 'standard',
        'ui_motion' => 'standard',
        'ui_sidebar_default' => 'expanded',
        'ui_brand_icon' => 'jobs',
        'ui_navigation_search' => true,
        'ui_home_categories' => true,
        'ui_home_companies' => true,
        'ui_job_preview' => true,
        'ui_search_salary' => true,
        'ui_company_navigation' => true,
    ];

    private const DEFAULT_DATE_FORMATS = [
        'de' => 'day_month_year_dot', 'en' => 'month_day_year_slash', 'es' => 'day_month_year_slash', 'et' => 'day_month_year_dot',
        'fr' => 'day_month_year_slash', 'it' => 'day_month_year_slash', 'lt' => 'year_month_day_dash', 'lv' => 'day_month_year_dot',
        'pl' => 'day_month_year_dot', 'pt' => 'day_month_year_slash', 'ru' => 'day_month_year_dot', 'uk' => 'day_month_year_dot',
    ];

    public function test_platform_defaults_are_defined_in_code(): void
    {
        $this->assertSame([
            'registration_enabled' => true,
            'maintenance_banner' => null,
            'max_active_jobs_per_employer' => 0,
            'candidate_headline_max' => 150,
            'candidate_headline_label' => 'headline',
            'candidate_headline_clearable' => true,
            'candidate_field_actions' => ['hide_clear' => [], 'enable_copy' => [], 'variant' => 'ghost', 'clear_icon' => 'close', 'copy_first' => false, 'overrides' => []],
            'job_field_actions' => self::DEFAULT_JOB_ACTIONS,
            'public_header_order' => self::DEFAULT_HEADER,
            'public_header_icons' => self::DEFAULT_HEADER_ICONS,
            'public_header_hidden' => [],
            'date_formats' => self::DEFAULT_DATE_FORMATS,
            ...self::DEFAULT_UI,
        ], PlatformSetting::defaults());
        $this->assertSame(PlatformSetting::defaults(), PlatformSetting::resolved());
        $this->assertTrue(PlatformSetting::get('registration_enabled'));
        $this->assertNull(PlatformSetting::get('maintenance_banner', 'fallback'));
        $this->assertSame('fallback', PlatformSetting::get('no_such_setting', 'fallback'));
        $this->assertNull(PlatformSetting::get('no_such_setting'));
    }

    public function test_platform_settings_are_validated_normalized_stored_and_cached(): void
    {
        $admin = $this->admin();

        PlatformSetting::set('registration_enabled', '0', $admin);
        PlatformSetting::set('maintenance_banner', '  Back at noon  ', $admin);
        PlatformSetting::set('max_active_jobs_per_employer', '25', $admin);

        $this->assertFalse(PlatformSetting::get('registration_enabled'));
        $this->assertSame('Back at noon', PlatformSetting::get('maintenance_banner'));
        $this->assertSame(25, PlatformSetting::get('max_active_jobs_per_employer'));
        $this->assertSame(3, PlatformSetting::count());
        $row = PlatformSetting::where('key', 'maintenance_banner')->firstOrFail();
        $this->assertSame('Back at noon', $row->value);
        $this->assertTrue($row->updater->is($admin));

        // The values are served from the cache until a write clears it.
        $this->assertTrue(Cache::has(PlatformSetting::CACHE_KEY));
        PlatformSetting::query()->where('key', 'max_active_jobs_per_employer')->update(['value' => '99']);
        $this->assertSame(25, PlatformSetting::get('max_active_jobs_per_employer'));
        PlatformSetting::set('maintenance_banner', '', null);
        $this->assertNull(PlatformSetting::get('maintenance_banner'));
        $this->assertSame(99, PlatformSetting::get('max_active_jobs_per_employer'));
        $this->assertNull(PlatformSetting::where('key', 'maintenance_banner')->firstOrFail()->updated_by);
        $this->assertSame(3, PlatformSetting::count(), 'a key is stored once');
    }

    public function test_invalid_platform_settings_are_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        PlatformSetting::set('theme', 'dark');
    }

    public function test_only_authorized_admins_can_open_or_save_platform_settings(): void
    {
        $url = '/api/v1/admin/settings';
        $data = ['ui_density' => 'comfortable'];
        $this->getJson($url)->assertUnauthorized();
        $this->patchJson($url, $data)->assertUnauthorized();
        Sanctum::actingAs($this->employer());
        $this->getJson($url)->assertForbidden();
        $this->patchJson($url, $data)->assertForbidden();
        Sanctum::actingAs($this->admin(AdminLevel::Analyst));
        $this->getJson($url)->assertForbidden();
        $this->patchJson($url, $data)->assertForbidden();
        $this->assertDatabaseCount(PlatformSetting::class, 0);
    }

    public function test_appearance_changes_persist_and_keep_public_data_allowlisted(): void
    {
        $public = '/api/v1/public/settings';
        $admin = '/api/v1/admin/settings';
        PlatformSetting::set('registration_enabled', false);
        PlatformSetting::set('max_active_jobs_per_employer', 24);
        PlatformSetting::set('maintenance_banner', 'Fixture announcement');
        PlatformSetting::query()->insert(['key' => 'internal_config', 'value' => '"private"']);
        $this->getJson($public)->assertOk()->assertExactJson(['data' => [
            'maintenance_banner' => 'Fixture announcement', 'public_header_order' => self::DEFAULT_HEADER, 'public_header_icons' => self::DEFAULT_HEADER_ICONS, 'public_header_hidden' => [], 'date_formats' => self::DEFAULT_DATE_FORMATS, ...self::DEFAULT_UI,
        ]]);
        $actor = $this->admin();
        Sanctum::actingAs($actor);
        $changes = [
            'ui_density' => 'comfortable', 'ui_card_radius' => 'soft', 'ui_motion' => 'fast',
            'ui_sidebar_default' => 'collapsed', 'ui_brand_icon' => 'companies', 'ui_navigation_search' => false,
            'ui_home_categories' => false, 'ui_home_companies' => false, 'ui_job_preview' => false,
            'ui_search_salary' => false, 'ui_company_navigation' => false,
        ];
        $expected = [
            'registration_enabled' => false, 'maintenance_banner' => 'Fixture announcement', 'max_active_jobs_per_employer' => 24,
            'candidate_headline_max' => 150, 'candidate_headline_label' => 'headline', 'candidate_headline_bounds' => ['min' => 20, 'max' => 150],
            'candidate_headline_clearable' => true,
            'candidate_field_actions' => ['hide_clear' => [], 'enable_copy' => [], 'variant' => 'ghost', 'clear_icon' => 'close', 'copy_first' => false, 'overrides' => []],
            'job_field_actions' => self::DEFAULT_JOB_ACTIONS,
            'public_header_order' => self::DEFAULT_HEADER,
            'public_header_icons' => self::DEFAULT_HEADER_ICONS,
            'public_header_hidden' => [],
            'date_formats' => self::DEFAULT_DATE_FORMATS,
            ...$changes,
        ];
        $response = $this->patchJson($admin, $changes)->assertOk();
        $expected['revision'] = PlatformSetting::revision(PlatformSetting::resolved());
        $response->assertExactJson(['data' => $expected]);
        $this->patchJson($admin, ['ui_density' => 'comfortable'])->assertOk()->assertExactJson(['data' => $expected]);
        $this->assertDatabaseCount(PlatformSetting::class, 4 + count($changes));
        $this->assertDatabaseHas(PlatformSetting::class, ['key' => 'ui_density', 'value' => '"comfortable"', 'updated_by' => $actor->id]);
        $this->assertDatabaseHas(PlatformSetting::class, ['key' => 'ui_home_companies', 'value' => 'false']);
        $this->assertDatabaseHas(AuditLog::class, ['actor_id' => $actor->id, 'action' => 'platform.settings_updated']);
        Cache::forget(PlatformSetting::CACHE_KEY);
        $this->getJson($admin)->assertOk()->assertExactJson(['data' => $expected]);
        $this->getJson($public)->assertOk()->assertExactJson(['data' => ['maintenance_banner' => 'Fixture announcement', 'public_header_order' => self::DEFAULT_HEADER, 'public_header_icons' => self::DEFAULT_HEADER_ICONS, 'public_header_hidden' => [], 'date_formats' => self::DEFAULT_DATE_FORMATS, ...$changes]]);
    }

    public function test_invalid_appearance_fields_reject_the_entire_update(): void
    {
        Sanctum::actingAs($this->admin());
        $this->patchJson('/api/v1/admin/settings', [
            'ui_density' => ['compact'], 'ui_card_radius' => '8px; background: url(x)', 'ui_motion' => null,
            'ui_sidebar_default' => 'automatic', 'ui_brand_icon' => '<svg></svg>', 'ui_home_companies' => '1',
            'ui_custom_css' => 'background: red', 'maintenance_banner' => 'Would otherwise be valid',
        ], ['Accept-Language' => 'fr'])->assertUnprocessable()->assertJsonValidationErrors([
            'ui_density', 'ui_card_radius', 'ui_motion', 'ui_sidebar_default', 'ui_brand_icon', 'ui_home_companies', 'ui_custom_css',
        ])->assertJsonPath('errors.ui_card_radius.0', 'Le champ coins des cartes est invalide.');
        $this->assertDatabaseCount(PlatformSetting::class, 0);
    }

    public function test_appearance_defaults_seed_idempotently_without_replacing_custom_values(): void
    {
        PlatformSetting::set('ui_card_radius', 'soft', $this->admin());
        PlatformSetting::set('maintenance_banner', 'Fixture announcement');
        $this->seed(PlatformUiSettingsSeeder::class);
        $this->seed(PlatformUiSettingsSeeder::class);
        $this->assertDatabaseCount(PlatformSetting::class, count(self::DEFAULT_UI) + 1);
        $this->getJson('/api/v1/public/settings')->assertOk()->assertExactJson(['data' => [
            'maintenance_banner' => 'Fixture announcement', 'public_header_order' => self::DEFAULT_HEADER, 'public_header_icons' => self::DEFAULT_HEADER_ICONS, 'public_header_hidden' => [], 'date_formats' => self::DEFAULT_DATE_FORMATS, ...self::DEFAULT_UI, 'ui_card_radius' => 'soft',
        ]]);
    }

    public function test_resolved_ui_values_ignore_malformed_storage_and_update_the_public_etag(): void
    {
        PlatformSetting::query()->insert([
            ['key' => 'ui_card_radius', 'value' => '"20px"'],
            ['key' => 'ui_job_preview', 'value' => '"false"'],
        ]);
        $public = '/api/v1/public/settings';
        $initial = $this->getJson($public)->assertOk()->assertJsonPath('data.ui_card_radius', 'standard')
            ->assertJsonPath('data.ui_job_preview', true)->headers->get('ETag');
        $this->assertIsString($initial);
        $this->getJson($public, ['If-None-Match' => $initial])->assertNotModified();

        Sanctum::actingAs($this->admin());
        $this->patchJson('/api/v1/admin/settings', ['ui_card_radius' => 'soft', 'ui_job_preview' => false])->assertOk();
        $updated = $this->getJson($public, ['If-None-Match' => $initial])->assertOk()
            ->assertJsonPath('data.ui_card_radius', 'soft')->assertJsonPath('data.ui_job_preview', false);
        $this->assertNotSame($initial, $updated->headers->get('ETag'));
    }

    /**
     * @return array<string, array{0: string, 1: mixed}>
     */
    public static function invalidPlatformValues(): array
    {
        return [
            'not a boolean' => ['registration_enabled', 'maybe'],
            'banner too long' => ['maintenance_banner', str_repeat('x', 501)],
            'negative limit' => ['max_active_jobs_per_employer', -1],
            'limit too high' => ['max_active_jobs_per_employer', 10001],
            'limit not a number' => ['max_active_jobs_per_employer', 'many'],
        ];
    }

    #[DataProvider('invalidPlatformValues')]
    public function test_platform_values_are_validated(string $key, mixed $value): void
    {
        try {
            PlatformSetting::set($key, $value);
            $this->fail("[{$key}] accepted an invalid value");
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
        }

        $this->assertDatabaseCount(PlatformSetting::class, 0);
    }

    public function test_user_setting_defaults_per_cabinet(): void
    {
        $this->assertSame([
            'notify_application_updates' => true,
            'notify_messages' => true,
            'profile_visibility' => true,
            'show_contact_to_employers' => false,
        ], UserSetting::schema(Cabinet::Candidate)->defaults());
        $this->assertSame([
            'notify_new_applications' => true,
            'notify_messages' => true,
            'digest' => 'off',
            'default_job_visibility' => 'active',
        ], UserSetting::schema(Cabinet::Employer)->defaults());
        $this->assertSame([], UserSetting::schema(Cabinet::Admin)->defaults());

        $this->assertSame(UserSetting::schema(Cabinet::Candidate)->defaults(), UserSetting::resolve($this->seeker()));
        $this->assertSame(UserSetting::schema(Cabinet::Employer)->defaults(), UserSetting::resolve($this->employer()));
        $this->assertSame([], UserSetting::resolve($this->admin()));
        $this->assertSame([], UserSetting::resolve(new User));
    }

    public function test_user_settings_are_validated_merged_and_scoped_to_the_cabinet(): void
    {
        $candidate = $this->seeker();

        $resolved = UserSetting::store($candidate, ['profile_visibility' => '0', 'show_contact_to_employers' => true, 'digest' => 'daily', 'junk' => 1]);
        $this->assertFalse($resolved['profile_visibility']);
        $this->assertTrue($resolved['show_contact_to_employers']);
        $this->assertTrue($resolved['notify_messages']);
        $this->assertArrayNotHasKey('digest', $resolved, 'a key of another cabinet is dropped');
        $this->assertArrayNotHasKey('junk', $resolved);

        UserSetting::store($candidate, ['notify_messages' => false]);
        $row = UserSetting::where('user_id', $candidate->id)->sole();
        $this->assertSame(['profile_visibility' => false, 'show_contact_to_employers' => true, 'notify_messages' => false], $row->data);
        $this->assertTrue($row->user->is($candidate));
        $this->assertFalse(UserSetting::resolve($candidate->fresh())['notify_messages']);

        $employer = $this->employer();
        $resolved = UserSetting::store($employer, ['digest' => 'weekly', 'default_job_visibility' => 'closed', 'notify_new_applications' => false, 'profile_visibility' => false]);
        $this->assertSame('weekly', $resolved['digest']);
        $this->assertSame('closed', $resolved['default_job_visibility']);
        $this->assertFalse($resolved['notify_new_applications']);
        $this->assertArrayNotHasKey('profile_visibility', $resolved);

        $this->assertSame([], UserSetting::store($this->admin(), ['profile_visibility' => false]));
        $this->assertSame(3, UserSetting::count());
    }

    public function test_invalid_user_settings_are_refused_and_nothing_is_stored(): void
    {
        $employer = $this->employer();

        foreach ([['digest' => 'hourly'], ['default_job_visibility' => 'hidden'], ['notify_messages' => 'sometimes']] as $values) {
            try {
                UserSetting::store($employer, $values);
                $this->fail('invalid settings accepted: '.json_encode($values));
            } catch (ValidationException $e) {
                $this->assertSame(array_keys($values), array_keys($e->errors()));
            }
        }

        $this->assertDatabaseCount(UserSetting::class, 0);
    }

    public function test_the_rules_are_ready_for_a_form_request_and_make_every_key_optional(): void
    {
        $rules = UserSetting::schema(Cabinet::Employer)->rules();

        $this->assertSame(['notify_new_applications', 'notify_messages', 'digest', 'default_job_visibility'], array_keys($rules));
        $this->assertTrue(Validator::make([], $rules)->passes());
        $this->assertTrue(Validator::make(['digest' => 'daily'], $rules)->passes());
        $this->assertTrue(Validator::make(['digest' => 'hourly'], $rules)->fails());
        $this->assertTrue(UserSetting::schema(Cabinet::Employer)->has('digest'));
        $this->assertFalse(UserSetting::schema(Cabinet::Employer)->has('profile_visibility'));
    }

    public function test_one_settings_row_per_user_with_an_empty_default_and_it_goes_with_the_user(): void
    {
        $user = $this->seeker();
        $other = $this->seeker();
        UserSetting::query()->insert(['user_id' => $other->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->assertSame('{}', UserSetting::query()->where('user_id', $other->id)->first(['data'])?->getRawOriginal('data'));
        $this->assertSame(UserSetting::schema(Cabinet::Candidate)->defaults(), UserSetting::resolve($other));

        UserSetting::store($user, ['notify_messages' => false]);
        try {
            UserSetting::query()->insert(['user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
            $this->fail('a second settings row for one user must violate the unique index');
        } catch (QueryException) {
            $this->assertSame(1, UserSetting::where('user_id', $user->id)->count());
        }

        $user->delete();
        $this->assertSame(0, UserSetting::where('user_id', $user->id)->count());
        $this->assertSame(1, UserSetting::count());
    }
}
