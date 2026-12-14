<?php

namespace Tests\Feature\Database;

use App\Models\Companies\Company;
use App\Models\Geography\City;
use App\Models\Geography\Region;
use App\Models\Icons\IconEntry;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Models\Localization\ManagedLocale;
use App\Models\Settings\PlatformSetting;
use App\Models\SystemHealth\SqliteForeignKeyViolation;
use App\Models\Users\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DevelopmentSeeder;
use Database\Seeders\SystemSeeder;
use Database\Seeders\UsersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Support\UsesGeographySeedFixture;
use Tests\TestCase;

final class SystemSeederTest extends TestCase
{
    use RefreshDatabase;
    use UsesGeographySeedFixture;

    public function test_default_seeder_installs_system_data_without_accounts_in_local_environment(): void
    {
        $this->useGeographySeedFixture();
        $this->app['env'] = 'local';

        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount(User::class, 0);
        $this->assertDatabaseCount(Company::class, 0);
        $this->assertDatabaseCount(JobListing::class, 0);
        $this->assertEqualsCanonicalizing(array_keys(PlatformSetting::defaults()), PlatformSetting::query()->pluck('key')->all());
        $this->assertDatabaseHas(ManagedLocale::class, ['code' => 'lt', 'active' => true]);
        $this->assertDatabaseHas(ReferenceEntry::class, ['kind' => 'currencies', 'code' => 'eur']);
        $this->assertDatabaseHas(Region::class, ['code' => 'LT-VL']);
        $this->assertDatabaseHas(City::class, ['name' => 'Vilnius', 'region_id' => Region::query()->where('code', 'LT-VL')->first(['id'])?->getRawOriginal('id')]);
        $this->getJson('/api/v1/public/references/categories?locale=fr&q=Ingénierie')
            ->assertOk()->assertJsonPath('data.0.name', 'Ingénierie, conception et automatisation');
    }

    public function test_reseed_fills_missing_defaults_and_preserves_admin_changes_and_stable_ids(): void
    {
        $this->useGeographySeedFixture();
        $this->seed(SystemSeeder::class);
        $profession = ReferenceEntry::query()->where('kind', 'professions')->whereHas('sourceRecords', fn ($source) => $source
            ->where('uri', 'http://data.europa.eu/esco/occupation/f2b15a0e-e65a-438a-affb-29b9d50b77d1'))->sole();
        $this->assertTrue($profession->occupationReferences()->wherePivot('kind', 'classification')->exists());
        $admin = $this->admin();
        Sanctum::actingAs($admin);
        $this->patchJson('/api/v1/admin/settings', ['ui_home_companies' => false])->assertOk();

        $categories = ReferenceEntry::query()->where(['kind' => 'categories', 'code' => 'product']);
        $entry = $categories->sole();
        $this->patchJson('/api/v1/admin/references/categories/'.$entry->native_id, [
            'name' => 'Product and research', 'labels' => ['fr' => 'Produit et recherche'],
            'active' => false, 'sort_order' => 80,
        ])->assertOk();
        ManagedLocale::query()->where('code', 'lt')->update(['active' => false]);
        ManagedLocale::query()->where('code', 'it')->delete();
        City::query()->where('name', 'Vilnius')->update([
            'labels' => json_encode(['en' => 'Vilnius (edited)'], JSON_THROW_ON_ERROR), 'sort_order' => 999,
        ]);
        $icon = IconEntry::query()->where('code', 'lucide:nut');
        $icon->update(['is_active' => false, 'sort_order' => 999]);
        $iconId = $icon->soleValue('id');
        PlatformSetting::query()->where('key', 'ui_job_preview')->delete();
        $cityIds = City::query()->orderBy('id')->pluck('id')->all();
        $expected = $categories->sole();

        $this->seed(SystemSeeder::class);
        $this->seed(SystemSeeder::class);

        $this->assertEquals($expected, $categories->sole());
        $this->assertSame($profession->id, ReferenceEntry::query()->where('kind', 'professions')->where('code', $profession->code)->sole()->id);
        $this->assertSame($cityIds, City::query()->orderBy('id')->pluck('id')->all());
        $this->assertDatabaseHas(City::class, ['name' => 'Vilnius', 'labels->en' => 'Vilnius (edited)', 'sort_order' => 999]);
        $this->assertDatabaseHas(ManagedLocale::class, ['code' => 'lt', 'active' => false]);
        $this->assertDatabaseHas(ManagedLocale::class, ['code' => 'it', 'active' => true]);
        $this->assertDatabaseHas(IconEntry::class, ['id' => $iconId, 'code' => 'lucide:nut', 'is_active' => false, 'sort_order' => 999]);
        $this->assertDatabaseHas(PlatformSetting::class, ['key' => 'ui_home_companies', 'updated_by' => $admin->id]);
        $this->getJson('/api/v1/public/settings')->assertOk()
            ->assertJsonPath('data.ui_home_companies', false)->assertJsonPath('data.ui_job_preview', true);
        $this->assertDatabaseCount(User::class, 1);
        $this->assertFalse(SqliteForeignKeyViolation::query()->exists());
    }

    public function test_initial_accounts_preserve_existing_access_and_do_not_restore_removed_memberships(): void
    {
        $owner = User::factory()->employer()->create(['email' => config('identity.development_sign_in.employer.email')]);
        $company = Company::factory()->for($owner)->create(['slug' => 'tech-corp']);
        $candidate = User::factory()->seeker()->create(['email' => 'translator@jobboard.test']);
        $other = User::factory()->employer()->create(['email' => 'interviewer@jobboard.test']);
        $existing = User::factory()->employer()->create(['email' => 'recruiter@local.jobboard.test']);

        $this->seed(UsersSeeder::class);

        self::assertTrue($candidate->refresh()->isSeeker());
        self::assertFalse($candidate->isAdmin());
        self::assertFalse($company->members()->whereIn('user_id', [$other->id, $existing->id])->exists());
        self::assertFalse(User::query()->where('email', 'recruiter@jobboard.test')->exists());
        $member = User::query()->where('email', 'employee@jobboard.test')->sole();
        $company->members()->where('user_id', $member->id)->sole()->delete();
        $member->update(['name' => 'Updated by a colleague']);
        $ids = User::query()->orderBy('id')->pluck('id')->all();

        $this->seed(UsersSeeder::class);

        self::assertSame($ids, User::query()->orderBy('id')->pluck('id')->all());
        self::assertSame('Updated by a colleague', $member->refresh()->name);
        self::assertFalse($company->members()->where('user_id', $member->id)->exists());
    }

    public function test_development_seeder_stops_even_with_force_in_non_development_environment(): void
    {
        $this->app['env'] = 'production';

        foreach ([DevelopmentSeeder::class, UsersSeeder::class] as $seeder) {
            $this->artisan('db:seed', ['--class' => $seeder, '--force' => true])->assertSuccessful();
        }

        $this->assertDatabaseCount(User::class, 0);
        $this->assertDatabaseCount(Company::class, 0);
        $this->assertDatabaseCount(JobListing::class, 0);
        $this->assertDatabaseCount(PlatformSetting::class, 0);
    }
}
