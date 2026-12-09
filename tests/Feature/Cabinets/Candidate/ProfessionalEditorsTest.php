<?php

namespace Tests\Feature\Cabinets\Candidate;

use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\Skills\Skill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfessionalEditorsTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/candidate';

    public function test_identity_links_phone_and_related_location_are_validated(): void
    {
        $county = $this->geographicRegion('LT', 'LT-VL', 'Vilniaus apskritis');
        $region = $county->id;
        $city = $this->geographicCity($county, 'Vilnius')->id;
        $otherCity = $this->geographicCity($this->geographicRegion('LV', 'LV-RIX', 'Rīga'), 'Rīga')->id;
        $candidate = $this->seeker();
        Sanctum::actingAs($candidate);
        $this->patchJson(self::API.'/profile', [
            'first_name' => 'Asta', 'last_name' => 'Petrauskė', 'professional_summary' => 'Engineer',
            'contact_email' => 'work@example.test', 'phone' => '+370 600 00000',
            'country_code' => 'LT', 'region_id' => $region, 'city_id' => $city,
            'linkedin' => 'https://www.linkedin.com/in/asta', 'github' => 'https://github.com/asta',
        ])->assertOk()->assertJsonPath('data.profile.professional_summary', 'Engineer')
            ->assertJsonPath('data.profile.about', 'Engineer')->assertJsonPath('data.profile.phone', '+37060000000')
            ->assertJsonPath('data.profile.city_id', $city)->assertJsonPath('data.email', $candidate->email);
        $this->patchJson(self::API.'/profile', [
            'phone' => '860000000', 'linkedin' => 'https://linkedin.com.example.test/in/a',
            'github' => 'https://github.com@example.test/a',
        ])->assertUnprocessable()->assertJsonValidationErrors(['phone', 'linkedin', 'github']);
        $this->patchJson(self::API.'/profile', ['city_id' => $otherCity])->assertUnprocessable()->assertJsonValidationErrors(['city_id']);

        Storage::fake('local');
        $image = UploadedFile::fake()->createWithContent('avatar.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aHzcAAAAASUVORK5CYII='));
        $this->postJson(self::API.'/profile/avatar', ['avatar' => $image])->assertOk()
            ->assertJsonPath('data.profile.avatar', self::API.'/profile/avatar')->assertJsonMissingPath('data.profile.avatar_path');
        $this->get(self::API.'/profile/avatar')->assertOk()->assertHeader('Content-Type', 'image/png');
        Sanctum::actingAs($this->seeker());
        $this->get(self::API.'/profile/avatar')->assertNotFound();
    }

    public function test_current_roles_can_overlap_and_owner_controls_timeline_order(): void
    {
        Sanctum::actingAs($this->seeker());
        $role = ['company_name' => 'Platform', 'job_title' => 'Backend engineer', 'start_date' => '2024-01-01', 'currently_working' => true];
        $first = $this->entry('work', $role + ['end_date' => '2026-01-01'])->assertCreated()
            ->assertJsonPath('data.details.end_date', null)->assertJsonPath('data.details.position', 'Backend engineer')->json('data.id');
        $second = $this->entry('work', ['start_date' => '2025-01-01'] + $role)->assertCreated()->json('data.id');
        $this->entry('work', ['currently_working' => false, 'end_date' => '2023-01-01'] + $role)
            ->assertUnprocessable()->assertJsonValidationErrors(['end_date']);
        $this->putJson(self::API.'/profile/experience/order', ['ids' => [$first, $second]])->assertOk();
        $this->getJson(self::API.'/profile/entries?type=work')
            ->assertJsonPath('data.0.id', $first)->assertJsonPath('data.1.id', $second);

        Sanctum::actingAs($this->seeker());
        $this->putJson(self::API.'/profile/experience/order', ['ids' => [$first, $second]])->assertNotFound();
    }

    public function test_skills_languages_and_certificate_links_are_unique_and_owned(): void
    {
        $skill = Skill::factory()->create();
        $this->reference('languages', 'fr');
        $candidate = $this->seeker();
        Sanctum::actingAs($candidate);
        $cert = $this->entry('certificate', ['name' => 'French', 'issuer' => 'Institute', 'issue_date' => '2022-01-01', 'does_not_expire' => true])
            ->assertCreated()->json('data.id');
        $this->entry('language', ['language_code' => 'fr', 'overall_level' => 'B2', 'speaking' => 'B1', 'certificate_id' => $cert])
            ->assertCreated()->assertJsonPath('data.details.proficiency', 'B2');
        $this->entry('language', ['language_code' => 'FR', 'overall_level' => 'C1'])
            ->assertUnprocessable();
        $this->entry('skill', ['skill_id' => $skill->id, 'level' => 'advanced', 'years_of_experience' => 4])
            ->assertCreated();
        $this->entry('skill', ['skill_id' => $skill->id, 'level' => 'advanced'])->assertUnprocessable();
        $this->assertTrue($candidate->skills()->whereKey($skill->id)->exists());

        Sanctum::actingAs($this->seeker());
        $this->entry('language', ['language_code' => 'fr', 'overall_level' => 'A2', 'certificate_id' => $cert])->assertUnprocessable();
    }

    public function test_portfolio_attachments_are_private_storage_and_scoped_to_the_owner(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $owner = $this->seeker();
        Sanctum::actingAs($owner);
        $entry = $this->entry('portfolio', [
            'title' => 'Application redesign', 'visibility' => 'private',
            'project_url' => 'https://example.test/project',
            'attachments' => [UploadedFile::fake()->create('review.pdf', 12, 'application/pdf')],
        ])->assertCreated()->assertJsonMissingPath('data.details.attachment_files')->json('data');
        $download = $entry['assets'][0]['url'];
        $this->get($download)->assertDownload('review.pdf');
        $this->assertSame([], Storage::disk('public')->allFiles());

        Sanctum::actingAs($this->seeker());
        $this->get($download)->assertNotFound();
        $this->deleteJson(self::API.'/profile/entries/'.$entry['id'])->assertNotFound();
        $this->assertNotNull(ProfileEntry::find($entry['id']));
    }

    public function test_external_portfolio_delivery_enforces_both_profile_and_project_visibility(): void
    {
        Storage::fake('local');
        $owner = $this->seeker();
        $employer = $this->employer();
        Sanctum::actingAs($owner);
        $asset = UploadedFile::fake()->create('details.pdf', 12, 'application/pdf');
        $created = $this->post(self::API.'/profile/entries', [
            'type' => 'portfolio',
            'data_json' => json_encode(['title' => 'Design system', 'visibility' => 'private'], JSON_THROW_ON_ERROR),
            'data' => ['attachments' => [$asset]],
        ], ['Accept' => 'application/json'])->assertCreated()->json('data');
        $suffix = '/candidates/'.$owner->id.'/portfolio/'.$created['id'].'/assets/'.$created['assets'][0]['id'];
        $this->patchJson(self::API.'/privacy', ['profile_audience' => 'public'])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->get('/api/v1/public'.$suffix)->assertNotFound();
        Sanctum::actingAs($employer);
        $this->get('/api/v1/employer'.$suffix)->assertNotFound();

        Sanctum::actingAs($owner);
        $this->patchJson(self::API.'/profile/entries/'.$created['id'], ['data' => ['visibility' => 'public']])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->get('/api/v1/public'.$suffix)->assertDownload('details.pdf');
        Sanctum::actingAs($employer);
        $this->get('/api/v1/employer'.$suffix)->assertDownload('details.pdf');

        Sanctum::actingAs($owner);
        $this->patchJson(self::API.'/privacy', ['hidden_company_ids' => [$employer->company->id]])->assertOk();
        Sanctum::actingAs($employer);
        $this->get('/api/v1/employer'.$suffix)->assertNotFound();
    }

    private function entry(string $type, array $data)
    {
        return $this->postJson(self::API.'/profile/entries', compact('type', 'data'));
    }

    private function reference(string $kind, string $code, ?int $parent = null): int
    {
        $existing = DB::table('reference_entries')->where(compact('kind', 'code'))->value('id');
        if ($existing) {
            if ($parent !== null) {
                DB::table('reference_entries')->where('id', $existing)->update(['parent_id' => $parent]);
            }

            return $existing;
        }

        return DB::table('reference_entries')->insertGetId([
            'kind' => $kind, 'code' => $code, 'name' => ucfirst($code), 'parent_id' => $parent,
            'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
