<?php

namespace Tests\Feature\Database;

use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use Database\Seeders\DevelopmentCompanyProfilesSeeder;
use Database\Seeders\SystemReferencesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class DevelopmentCompanyProfilesTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_profiles_fill_the_initial_workspace_and_keep_editorial_changes_on_repeat(): void
    {
        $disk = Storage::fake('local');
        $this->seed(SystemReferencesSeeder::class);
        $city = $this->geographicCity($this->geographicRegion('LT', 'LT-VL', 'Vilniaus apskritis'), 'Vilnius');
        $this->freezeSecond();
        $techOwner = User::factory()->employer()->create(['name' => 'Test Employer', ...config('identity.development_sign_in.employer')]);
        $tech = Company::factory()->for($techOwner)->create(['name' => 'Tech Corp', 'slug' => 'tech-corp']);
        $oldOwner = User::factory()->employer()->create(['email' => 'owner-1@jobboard.test']);
        $legacy = Company::factory()->for($oldOwner)->create(['name' => 'Old Works', 'slug' => 'old-works-aB43']);
        JobListing::factory()->count(2)->for($legacy)->create();
        $other = Company::factory()->for(User::factory()->employer()->create(['email' => 'authored@example.org']))->create(['name' => 'Real Works', 'slug' => 'real-works-1234']);
        $original = $other->refresh()->getAttributes();
        $edited = Company::factory()->for(User::factory()->employer()->create(['email' => 'owner-2@jobboard.test']))->create([
            'description' => 'Tekstą sukūrė pati įmonė.', 'website' => 'https://custom.example',
        ]);
        $edited->publicProfile()->create(['public_address' => 'Savininko adresas', 'mission' => 'Savininko tekstas', 'employee_count' => 0]);

        $this->artisan('db:seed', ['--class' => DevelopmentCompanyProfilesSeeder::class, '--force' => true])->assertSuccessful();

        $profile = $tech->refresh()->publicProfile;
        self::assertSame($city->id, $profile->city_id);
        self::assertSame($city->region_id, $profile->region_id);
        self::assertSame('LT', $profile->country_code);
        self::assertSame('Katedros aikštė, Vilnius', $profile->public_address);
        self::assertSame(54.6858, $profile->office_latitude);
        self::assertSame(25.2878, $profile->office_longitude);
        self::assertNotNull($profile->industry_id);
        self::assertEqualsCanonicalizing(['lt', 'en'], $profile->company_languages);
        foreach (['short_description', 'history', 'mission', 'culture', 'development', 'benefits', 'work_conditions', 'hiring_process', 'products_services', 'public_email', 'public_phone', 'careers_url', 'office_hours', 'arrival_instructions', 'accessibility_info', 'linkedin_url', 'facebook_url'] as $field) {
            self::assertNotEmpty($profile->{$field}, $field);
        }
        self::assertStringContainsString('programas', $tech->description);
        self::assertStringEndsWith('.example', $profile->public_email);
        self::assertSame($oldOwner->id, $legacy->refresh()->user_id);
        self::assertNotNull($legacy->refresh()->publicProfile->products_services);
        foreach ([$tech, $legacy, $edited->refresh()] as $company) {
            $logo = $this->getJson('/api/v1/public/companies/'.$company->slug)->assertOk()->json('data.logo');
            self::assertNotEmpty($logo);
            $bytes = $this->get($logo)->assertOk()->assertHeader('Content-Type', 'image/webp')->streamedContent();
            self::assertSame('image/webp', getimagesizefromstring($bytes)['mime']);
        }
        self::assertSame($original, $other->refresh()->getAttributes());
        self::assertNull($other->publicProfile);
        self::assertSame('authored@example.org', $other->user->email);
        self::assertSame('Tekstą sukūrė pati įmonė.', $edited->description);
        self::assertSame('https://custom.example', $edited->website);
        self::assertSame(0, $edited->publicProfile->employee_count);
        self::assertSame('Savininko tekstas', $edited->publicProfile->mission);
        self::assertSame('Savininko adresas', $edited->publicProfile->public_address);
        self::assertNull($edited->publicProfile->office_latitude);

        $profile->update(['office_hours' => null, 'short_description' => 'Pataisytas aprašymas']);
        $tech->update(['description' => 'Naujas įmonės tekstas', 'website' => 'http://leuschke.net/']);
        $attributes = $profile->refresh()->getAttributes();
        $files = $disk->allFiles();
        $this->travel(1)->days();
        $this->seed(DevelopmentCompanyProfilesSeeder::class);
        self::assertSame($attributes, $profile->refresh()->getAttributes());
        self::assertSame('Naujas įmonės tekstas', $tech->refresh()->description);
        self::assertSame('http://leuschke.net/', $tech->website);
        self::assertSame($files, $disk->allFiles());
    }

    public function test_force_cannot_seed_company_profiles_or_images_in_production(): void
    {
        $disk = Storage::fake('local');
        $company = Company::factory()->for(User::factory()->employer()->create())->create();
        $attributes = $company->refresh()->getAttributes();
        $this->app->detectEnvironment(static fn () => 'production');

        $this->artisan('db:seed', ['--class' => DevelopmentCompanyProfilesSeeder::class, '--force' => true])->assertSuccessful();
        self::assertSame($attributes, $company->refresh()->getAttributes());
        self::assertNull($company->publicProfile);
        self::assertSame([], $disk->allFiles());
    }
}
