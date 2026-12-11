<?php

namespace Tests\Feature\Companies;

use App\Models\Companies\CompanyOffice;
use Database\Factories\Companies\CompanyDepartmentFactory;
use Database\Seeders\SystemLanguagesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class CompanyMediaMetadataTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/employer/company/media';

    public function test_manager_uploads_independent_gallery_categories_and_localizes_public_copy(): void
    {
        Storage::fake('local');
        $this->seed(SystemLanguagesSeeder::class);
        $owner = $this->employer();
        $company = $owner->company()->sole();
        $office = CompanyOffice::factory()->for($company)->create();
        $department = CompanyDepartmentFactory::new()->for($company)->create();
        Sanctum::actingAs($owner);

        $team = $this->upload('team');
        $workplace = $this->upload('workplace');
        $anotherTeam = $this->upload('team');
        $this->assertNotSame($team['id'], $anotherTeam['id']);

        $fields = [
            'title' => 'Product workshop', 'description' => 'A fictional team preparing a demonstration.',
            'caption' => 'Monday session', 'alt_text' => 'Two desks in the workshop.',
            'sort_order' => 3, 'focal_x' => 35.5, 'focal_y' => 67.5,
            'location_id' => $office->id, 'department_id' => $department->id,
            'translations' => ['lt' => ['title' => 'Produktų dirbtuvės', 'alt_text' => 'Du stalai dirbtuvėse.']],
        ];
        $this->patchJson(self::API.'/'.$team['id'], $fields)->assertOk()
            ->assertJsonPath('data.title', $fields['title'])->assertJsonPath('data.focal_x', 35.5)
            ->assertJsonPath('data.translations.lt.title', 'Produktų dirbtuvės');

        $this->patchJson(self::API.'/'.$team['id'], ['translations' => ['lt' => ['caption' => 'Pirmadienio susitikimas']]])
            ->assertOk()->assertJsonPath('data.translations.lt.title', 'Produktų dirbtuvės');
        $this->getJson('/api/v1/employer/company')->assertOk()->assertJsonFragment(['caption' => 'Monday session']);

        Auth::forgetGuards();
        $response = $this->getJson('/api/v1/public/companies/'.$company->slug, ['Accept-Language' => 'lt'])
            ->assertOk()->assertJsonCount(3, 'data.profile.gallery');
        $gallery = collect($response->json('data.profile.gallery'))->keyBy('id');
        self::assertSame($workplace['id'], $gallery->get($workplace['id'])['id']);
        self::assertSame('Produktų dirbtuvės', $gallery->get($team['id'])['title']);
        self::assertSame('Pirmadienio susitikimas', $gallery->get($team['id'])['caption']);
        self::assertSame(35.5, $gallery->get($team['id'])['focal_x']);
        self::assertArrayNotHasKey('department_id', $gallery->get($team['id']));
        self::assertArrayNotHasKey('translations', $gallery->get($team['id']));
        $this->get($team['url'])->assertOk()->assertHeader('Content-Type', 'image/webp');
    }

    public function test_private_image_has_no_public_url_access_while_owner_can_change_visibility(): void
    {
        Storage::fake('local');
        $owner = $this->employer();
        $other = $this->employer();
        $company = $owner->company()->sole();
        $foreignOffice = CompanyOffice::factory()->for($other->company()->sole())->create();
        Sanctum::actingAs($owner);
        $photo = $this->upload('equipment');
        $cover = $this->upload('cover');
        $logo = $this->upload('logo');
        $this->patchJson(self::API.'/'.$photo['id'], ['location_id' => $foreignOffice->id])->assertUnprocessable()
            ->assertJsonValidationErrors('location_id');
        $this->patchJson(self::API.'/'.$photo['id'], ['focal_x' => 20])->assertUnprocessable()->assertJsonValidationErrors('focal_y');
        $this->patchJson(self::API.'/'.$logo['id'], ['visibility' => 'private'])->assertUnprocessable()->assertJsonValidationErrors('visibility');
        $this->patchJson(self::API.'/'.$cover['id'], ['visibility' => 'private'])->assertOk();
        $this->patchJson(self::API.'/'.$photo['id'], ['title' => 'Private asset', 'visibility' => 'private'])->assertOk();
        $this->get($photo['url'].'?w=256')->assertOk();
        $this->get($cover['url'])->assertOk();

        Sanctum::actingAs($other);
        $this->patchJson(self::API.'/'.$photo['id'].'?company_id='.$company->id, ['title' => 'Foreign change'])->assertForbidden();
        $this->get($photo['url'].'?w=256')->assertNotFound();

        Auth::forgetGuards();
        $this->get($photo['url'])->assertNotFound();
        $this->get($cover['url'])->assertNotFound();
        $this->get($logo['url'])->assertOk();
        $this->getJson('/api/v1/public/companies/'.$company->slug)->assertOk()
            ->assertJsonCount(0, 'data.profile.gallery')->assertJsonPath('data.profile.cover_url', null)
            ->assertJsonMissing(['title' => 'Private asset']);
    }

    private function upload(string $type): array
    {
        return $this->post(self::API, [
            'type' => $type, 'image' => UploadedFile::fake()->image($type.'.png', 60, 60),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.type', $type)->json('data');
    }
}
