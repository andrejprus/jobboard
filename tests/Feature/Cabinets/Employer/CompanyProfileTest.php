<?php

namespace Tests\Feature\Cabinets\Employer;

use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\Users\User;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CompanyProfileTest extends TestCase
{
    use RefreshDatabase;

    private const EDIT = '/api/v1/employer/company';

    public function test_profile_uses_a_size_code_and_discloses_only_public_geography(): void
    {
        $country = Country::query()->where('code', 'LT')->firstOrFail();
        $region = Region::factory()->for($country)->create(['name' => 'Vilniaus apskritis', 'labels' => ['en' => 'Vilnius County']]);
        $city = City::factory()->for($region)->create(['name' => 'Vilnius']);
        $owner = $this->employer();
        $owner->company->publicProfile()->create(['size' => 'Historic headcount']);
        Sanctum::actingAs($owner);

        $this->getJson(self::EDIT)->assertOk()
            ->assertJsonPath('data.profile.size', 'Historic headcount')->assertJsonPath('data.profile.company_size', null);
        $this->patchJson(self::EDIT, ['company_size' => 'custom-size'])
            ->assertUnprocessable()->assertJsonValidationErrors('company_size');
        $this->patchJson(self::EDIT, [
            'company_size' => '50-249', 'country_code' => 'LT', 'region_id' => $region->id, 'city_id' => $city->id,
            'address' => 'Private office address', 'postal_code' => '01234',
            'verification_status' => 'verified',
        ])->assertOk()->assertJsonPath('data.profile.company_size', '50-249')
            ->assertJsonPath('data.profile.office_address', 'Private office address')->assertJsonPath('data.verified', false);

        $this->getJson('/api/v1/public/companies/'.$owner->company->slug.'?locale=en')
            ->assertOk()->assertJsonPath('data.profile.size', '50-249')->assertJsonPath('data.profile.company_size', '50-249')
            ->assertJsonPath('data.profile.location', ['country' => 'Lithuania', 'region' => 'Vilnius County', 'city' => 'Vilnius'])
            ->assertJsonMissingPath('data.profile.office_address')->assertJsonPath('data.profile.postal_code', null);
    }

    public function test_french_registration_numbers_follow_the_selected_jurisdiction(): void
    {
        $owner = $this->employer();
        Country::factory()->create(['code' => 'FR']);
        Sanctum::actingAs($owner);
        $this->patchJson(self::EDIT, ['country_code' => 'FR', 'registration_number' => 'not-a-siren'])
            ->assertUnprocessable()->assertJsonValidationErrors('registration_number');
        $this->patchJson(self::EDIT, ['country_code' => 'FR', 'registration_number' => '123 456 789'])
            ->assertOk()->assertJsonPath('data.profile.registration_number', '123 456 789');
    }

    public function test_creation_and_public_projection_preserve_explicit_contacts_and_keep_private_fields_out(): void
    {
        $owner = User::factory()->employer()->create();
        Sanctum::actingAs($owner);

        $this->postJson('/api/companies', [
            'name' => 'North Studio',
            'slug' => 'north-studio',
            'short_description' => 'A software studio',
            'website_url' => 'https://north.example',
            'company_history' => 'Started with a small engineering team.',
            'working_environment' => 'Flexible working hours.',
            'legal_address' => 'Private headquarters',
            'public_address' => 'Public office',
            'email' => 'private@north.example',
            'public_email' => 'jobs@north.example',
            'verification_status' => 'verified',
        ])->assertCreated()->assertJsonPath('slug', 'north-studio');

        $this->getJson('/api/v1/public/companies/north-studio')
            ->assertOk()
            ->assertJsonPath('data.website', 'https://north.example')
            ->assertJsonPath('data.verified', false)
            ->assertJsonPath('data.profile.short_description', 'A software studio')
            ->assertJsonPath('data.profile.company_history', 'Started with a small engineering team.')
            ->assertJsonPath('data.profile.public_address', 'Public office')
            ->assertJsonPath('data.profile.public_email', 'jobs@north.example')
            ->assertJsonMissingPath('data.profile.email')
            ->assertJsonMissingPath('data.profile.legal_address');
    }

    public function test_slugs_are_unique_and_unchanged_when_the_company_is_renamed(): void
    {
        $owner = $this->employer();
        $owner->company->update(['slug' => 'north-studio']);
        $creator = $this->employerWithoutCompany();
        Sanctum::actingAs($creator);
        $this->postJson('/api/companies', ['name' => 'Studio', 'slug' => 'north-studio'])
            ->assertUnprocessable()->assertJsonValidationErrors('slug');
        $this->postJson('/api/companies', ['name' => 'Studio', 'slug' => '../north-studio'])
            ->assertUnprocessable()->assertJsonValidationErrors('slug');

        Sanctum::actingAs($owner);
        $this->patchJson(self::EDIT, ['name' => 'Renamed Studio', 'slug' => 'renamed-studio'])
            ->assertOk()->assertJsonPath('data.slug', 'north-studio');
        $this->getJson('/api/v1/public/companies/north-studio')
            ->assertOk()->assertJsonPath('data.name', 'Renamed Studio');
    }

    public function test_reference_fields_and_country_changes_use_current_data(): void
    {
        $industry = app(ReferenceCatalog::class)->write('industries', null, ['name' => 'Software', 'code' => 'software']);
        $owner = $this->employer();
        Sanctum::actingAs($owner);
        $this->patchJson(self::EDIT, [
            'country_code' => 'LT', 'registration_number' => '123456789', 'vat_number' => 'LT123456789',
            'public_address' => 'Public office', 'postal_code' => '01234', 'industry_id' => $industry->id,
        ])->assertOk()->assertJsonPath('data.profile.industry_id', $industry->id);
        $this->getJson('/api/v1/public/companies/'.$owner->company->slug)
            ->assertOk()->assertJsonPath('data.profile.industry', 'Software')->assertJsonPath('data.profile.postal_code', '01234');
        $this->patchJson(self::EDIT, ['country_code' => 'EE'])->assertUnprocessable()
            ->assertJsonValidationErrors(['registration_number', 'vat_number']);
        $this->patchJson(self::EDIT, [
            'country_code' => 'EE', 'registration_number' => '12345678', 'vat_number' => 'EE123456789',
        ])->assertOk()->assertJsonPath('data.profile.country_code', 'EE');
        $this->patchJson(self::EDIT, ['industry_id' => 99999, 'company_languages' => ['no-such-language']])
            ->assertUnprocessable()->assertJsonValidationErrors(['industry_id', 'company_languages.0']);
    }

    public function test_private_update_uses_saved_country_for_registration_numbers_and_validates_boundaries(): void
    {
        $owner = $this->employer();
        $owner->company->publicProfile()->create(['country_code' => 'LT']);
        Sanctum::actingAs($owner);

        $this->patchJson(self::EDIT, [
            'name' => 'x',
            'short_description' => str_repeat('x', 501),
            'founded_year' => now()->year + 1,
            'registration_number' => '123',
            'vat_number' => 'DE123456789',
            'linkedin_url' => 'https://other.example/company/north',
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'name', 'short_description', 'founded_year', 'registration_number', 'vat_number', 'linkedin_url',
        ]);

        $this->patchJson(self::EDIT, [
            'legal_name' => 'North Studio UAB', 'registration_number' => '123456789',
            'vat_number' => 'LT123456789', 'description' => str_repeat('x', 20000),
            'verification_status' => 'verified', 'verified_at' => now()->toIso8601String(),
        ])->assertOk()->assertJsonPath('data.profile.registration_number', '123456789')
            ->assertJsonPath('data.verified', false);

        $this->patchJson(self::EDIT, ['description' => str_repeat('x', 20001)])
            ->assertUnprocessable()->assertJsonValidationErrors('description');
    }

    public function test_creation_and_update_share_the_twenty_thousand_character_rich_description_limit(): void
    {
        Sanctum::actingAs($this->employerWithoutCompany());
        $document = fn (int $length) => ['type' => 'doc', 'content' => [[
            'type' => 'paragraph', 'content' => [['type' => 'text', 'text' => str_repeat('a', $length)]],
        ]]];

        $this->postJson('/api/companies', ['name' => 'Long profile', 'description_document' => $document(20001)])
            ->assertUnprocessable()->assertJsonValidationErrors('description_document');
        $this->postJson('/api/companies', ['name' => 'Long profile', 'description_document' => $document(20000)])
            ->assertCreated()->assertJsonPath('description', str_repeat('a', 20000));
        $this->patchJson(self::EDIT, ['description_document' => $document(20001)])
            ->assertUnprocessable()->assertJsonValidationErrors('description_document');
        $this->patchJson(self::EDIT, ['description_document' => $document(20000)])
            ->assertOk()->assertJsonPath('data.description_document', $document(20000));
    }

    public function test_company_image_variant_limits_dimensions_and_checks_publication(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->employer());
        $image = UploadedFile::fake()->image('logo.png', 800, 400);
        $asset = $this->postJson(self::EDIT.'/media', ['type' => 'logo', 'image' => $image])
            ->assertCreated()->json('data');
        $response = $this->get($asset['url'].'?w=40')->assertOk()->assertHeader('Content-Type', 'image/webp');
        $dimensions = getimagesizefromstring($response->streamedContent());
        $this->assertSame([40, 20], array_slice($dimensions, 0, 2));
        $this->getJson($asset['url'].'?w=999999')->assertUnprocessable()->assertJsonValidationErrors('w');
        $this->deleteJson(self::EDIT.'/media/'.$asset['id'])->assertNoContent();
        $this->get($asset['url'].'?w=40')->assertNotFound();
    }

    public function test_raster_uploads_are_company_scoped_and_public_only_while_attached(): void
    {
        $disk = Storage::fake('local');
        $owner = $this->employer();
        $other = $this->employer();
        Sanctum::actingAs($owner);

        $upload = fn (string $name = 'office.png') => UploadedFile::fake()->createWithContent($name, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jR1sAAAAASUVORK5CYII=',
        ));
        $this->postJson(self::EDIT.'/media', ['type' => 'logo', 'image' => $upload('office.svg')])
            ->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->postJson(self::EDIT.'/media', ['type' => 'logo', 'image' => $upload()->size(5121)])
            ->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->postJson(self::EDIT.'/media', ['type' => 'cover', 'image' => $upload()->size(10241)])
            ->assertUnprocessable()->assertJsonValidationErrors('image');
        $this->postJson(self::EDIT.'/media', [
            'company_id' => $other->company->id, 'type' => 'logo', 'image' => $upload(),
        ])->assertForbidden();

        $cover = $this->postJson(self::EDIT.'/media', ['type' => 'cover', 'image' => $upload()->size(10240)])
            ->assertCreated()->json('data');
        $replacement = $this->postJson(self::EDIT.'/media', ['type' => 'cover', 'image' => $upload()])
            ->assertCreated()->json('data');
        $this->get($cover['url'])->assertNotFound();
        $this->getJson('/api/v1/public/companies/'.$owner->company->slug)
            ->assertOk()->assertJsonPath('data.profile.cover_url', $replacement['url']);
        $this->deleteJson(self::EDIT.'/media/'.$replacement['id'])->assertNoContent();

        $result = $this->postJson(self::EDIT.'/media', ['type' => 'office', 'image' => $upload()])
            ->assertCreated()->json('data');
        $file = $result['id'];
        $this->get($result['url'])->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->getJson('/api/v1/public/companies/'.$owner->company->slug)
            ->assertOk()->assertJsonPath('data.profile.office_photos.0', $result['url']);

        Sanctum::actingAs($other);
        $this->deleteJson(self::EDIT.'/media/'.$file)->assertNotFound();
        Sanctum::actingAs($owner);
        $this->deleteJson(self::EDIT.'/media/'.$file)->assertNoContent();
        $this->get($result['url'])->assertNotFound();
        self::assertSame([], $disk->allFiles());
    }
}
