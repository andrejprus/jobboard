<?php

namespace Tests\Feature\Cabinets\Candidate;

use App\Models\CandidateProfiles\Profile;
use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\JobCategories\JobType;
use App\Models\JobCategories\ReferenceEntry;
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

    public function test_avatar_image_variant_keeps_private_access_checks(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->seeker());
        $this->postJson(self::API.'/profile/avatar', ['avatar' => UploadedFile::fake()->image('avatar.png', 600, 600)])->assertOk();
        $response = $this->get(self::API.'/profile/avatar?w=80')->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame([80, 80], array_slice(getimagesizefromstring($response->streamedContent()), 0, 2));
        Sanctum::actingAs($this->seeker());
        $this->get(self::API.'/profile/avatar?w=80')->assertNotFound();
    }

    public function test_professional_references_preserve_authored_labels_and_existing_inactive_values(): void
    {
        $profession = $this->reference('professions', 'software-development');
        $this->reference('professions', 'technical-writing');
        $this->reference('experience_levels', 'senior');
        $industry = $this->reference('industries', 'technology');
        Sanctum::actingAs($this->seeker());

        $values = [
            'profession' => 'Application engineer',
            'profession_code' => 'software-development',
            'additional_profession_codes' => ['technical-writing'],
            'experience_level_code' => 'senior',
            'industry_ids' => [$industry],
        ];
        $this->patchJson(self::API.'/profile', $values)->assertOk()
            ->assertJsonPath('data.profile.profession', 'Application engineer')
            ->assertJsonPath('data.profile.profession_code', 'software-development')
            ->assertJsonPath('data.profile.additional_profession_codes', ['technical-writing'])
            ->assertJsonPath('data.profile.experience_level_code', 'senior')
            ->assertJsonPath('data.profile.industry_ids', [$industry]);

        ReferenceEntry::query()->whereIn('id', [$profession, $industry])->update(['active' => false]);
        $this->patchJson(self::API.'/profile', ['profession' => 'Backend application engineer'] + $values)
            ->assertOk()->assertJsonPath('data.profile.profession', 'Backend application engineer');
        $this->patchJson(self::API.'/profile', ['additional_profession_codes' => ['technical-writing', 'software-development']])
            ->assertUnprocessable()->assertJsonValidationErrors(['additional_profession_codes.1']);
        $this->patchJson(self::API.'/profile', ['experience_level_code' => 'unsupported'])
            ->assertUnprocessable()->assertJsonValidationErrors(['experience_level_code']);
        $this->patchJson(self::API.'/profile', ['industry_ids' => [$profession]])
            ->assertUnprocessable()->assertJsonValidationErrors(['industry_ids.0']);

        Sanctum::actingAs($this->seeker());
        $this->patchJson(self::API.'/profile', ['profession_code' => 'software-development', 'industry_ids' => [$industry]])
            ->assertUnprocessable()->assertJsonValidationErrors(['profession_code', 'industry_ids.0']);
    }

    public function test_education_reference_is_independent_of_the_original_degree_title(): void
    {
        $bachelor = $this->reference('education_levels', 'bachelor');
        Sanctum::actingAs($this->seeker());
        $data = ['institution' => 'Institute', 'degree' => 'BSc in Computing', 'education_level_code' => 'bachelor'];
        $id = $this->entry('education', $data)
            ->assertCreated()->assertJsonPath('data.details.degree', 'BSc in Computing')
            ->assertJsonPath('data.details.education_level_code', 'bachelor')->json('data.id');

        ReferenceEntry::query()->where('id', $bachelor)->update(['active' => false]);
        $this->patchJson(self::API.'/profile/entries/'.$id, ['data' => ['degree' => 'BSc'] + $data])
            ->assertOk()->assertJsonPath('data.details.degree', 'BSc')->assertJsonPath('data.details.education_level_code', 'bachelor');
        $this->entry('education', $data)->assertUnprocessable()->assertJsonValidationErrors(['education_level_code']);
    }

    public function test_a_hidden_catalog_branch_cannot_be_chosen_for_a_new_profession(): void
    {
        $category = $this->reference('categories', 'engineering-fixture');
        $profession = $this->reference('professions', 'engineering-research');
        ReferenceEntry::query()->where('id', $profession)->update(['parent_id' => $category]);
        $values = ['profession_code' => 'engineering-research'];
        $owner = $this->seeker();
        Sanctum::actingAs($owner);
        $this->patchJson(self::API.'/profile', $values)->assertOk();

        ReferenceEntry::query()->where('id', $category)->update(['active' => false]);
        $this->patchJson(self::API.'/profile', $values)->assertOk();
        Sanctum::actingAs($this->seeker());
        $this->patchJson(self::API.'/profile', $values)->assertUnprocessable()->assertJsonValidationErrors(['profession_code']);
        Sanctum::actingAs($this->employer());
        $this->getJson('/api/v1/employer/candidate-search?profession_code=engineering-research')
            ->assertUnprocessable()->assertJsonValidationErrors(['profession_code']);
    }

    public function test_inactive_employment_type_can_be_retained_but_cannot_be_chosen_for_new_work(): void
    {
        $type = JobType::factory()->create();
        $reference = $this->reference('employment_types', 'part-time-team');
        ReferenceEntry::query()->where('id', $reference)->update(['native_id' => $type->id]);
        $this->reference('positions', 'engineer');
        Sanctum::actingAs($this->seeker());
        $data = [
            'company_name' => 'Studio', 'job_title' => 'Application engineer', 'position_code' => 'engineer',
            'start_date' => '2025-01-01', 'employment_type_id' => $type->id,
        ];
        $id = $this->entry('work', $data)->assertCreated()
            ->assertJsonPath('data.details.job_title', 'Application engineer')
            ->assertJsonPath('data.details.position_code', 'engineer')->json('data.id');
        $this->entry('work', ['position_code' => 'unsupported'] + $data)
            ->assertUnprocessable()->assertJsonValidationErrors(['position_code']);

        ReferenceEntry::query()->where('id', $reference)->update(['active' => false]);
        $this->patchJson(self::API.'/profile/entries/'.$id, ['data' => ['job_title' => 'Lead engineer'] + $data])
            ->assertOk()->assertJsonPath('data.details.employment_type_id', $type->id);
        $this->entry('work', $data)->assertUnprocessable()->assertJsonValidationErrors(['employment_type_id']);
    }

    public function test_preference_lists_can_keep_previous_inactive_options_when_adding_active_ones(): void
    {
        $prior = $this->reference('industries', 'technology');
        $current = $this->reference('industries', 'manufacturing');
        Sanctum::actingAs($this->seeker());
        $this->patchJson(self::API.'/preferences', ['preferred_industries' => [$prior]])->assertOk();
        ReferenceEntry::query()->where('id', $prior)->update(['active' => false]);

        $this->patchJson(self::API.'/preferences', ['preferred_industries' => [$prior, $current]])->assertOk()
            ->assertJsonPath('data.preferred_industries', [$prior, $current]);
        Sanctum::actingAs($this->seeker());
        $this->patchJson(self::API.'/preferences', ['preferred_industries' => [$prior, $current]])
            ->assertUnprocessable()->assertJsonValidationErrors(['preferred_industries.0']);
    }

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
        $this->patchJson(self::API.'/profile', ['avatar' => 'https://example.test/portrait.png'])
            ->assertUnprocessable()->assertJsonValidationErrors(['avatar']);
        $image = UploadedFile::fake()->image('avatar.png', 10, 10);
        $this->postJson(self::API.'/profile/avatar', ['avatar' => UploadedFile::fake()->create('avatar.png', 1, 'image/png')])
            ->assertUnprocessable()->assertJsonValidationErrors(['avatar']);
        $this->postJson(self::API.'/profile/avatar', ['avatar' => (clone $image)->size(5121)])
            ->assertUnprocessable()->assertJsonValidationErrors(['avatar']);
        $this->postJson(self::API.'/profile/avatar', ['avatar' => $image])->assertOk()
            ->assertJsonPath('data.profile.avatar', self::API.'/profile/avatar')->assertJsonMissingPath('data.profile.avatar_path');
        $this->get(self::API.'/profile/avatar')->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->get(self::API.'/profile/avatar?w=96')->assertOk()
            ->assertHeader('Content-Type', 'image/webp')->assertHeader('Cache-Control', 'no-store, private');
        Sanctum::actingAs($this->seeker());
        $this->get(self::API.'/profile/avatar')->assertNotFound();
        $this->get(self::API.'/profile/avatar?w=96')->assertNotFound();
    }

    public function test_profile_accepts_requested_contact_names_and_keeps_canonical_language_and_account_email(): void
    {
        $candidate = $this->seeker(['preferred_locale' => 'en']);
        Profile::query()->create(['user_id' => $candidate->id, 'data' => ['timezone' => 'UTC']]);
        Sanctum::actingAs($candidate);
        $contacts = [
            'email' => 'career@example.test',
            'website_url' => 'https://example.test/asta',
            'portfolio_url' => 'https://example.test/portfolio',
            'linkedin_url' => 'https://lt.linkedin.com/in/asta',
            'github_url' => 'https://github.com/asta',
            'gitlab_url' => 'https://gitlab.com/asta',
            'additional_professional_links' => ['http://example.test/project'],
        ];
        $response = $this->patchJson(self::API.'/profile', [
            'first_name' => 'Asta', 'preferred_locale' => 'lt', 'timezone' => 'Etc/GMT',
            ...$contacts,
        ])->assertOk()->assertJsonMissingPath('data.profile.timezone')->assertJsonPath('data.email', $candidate->email);
        foreach ($contacts as $field => $value) {
            $response->assertJsonPath('data.profile.'.$field, $value);
        }
        $response->assertJsonPath('data.profile.contact_email', $contacts['email'])
            ->assertJsonPath('data.profile.github', $contacts['github_url']);
        $this->assertSame('lt', $candidate->fresh()->preferred_locale);
        $this->assertSame('UTC', $candidate->careerProfile()->value('data')['timezone']);

        $this->patchJson(self::API.'/profile', [
            'preferred_locale' => 'unrecognized',
            'email' => 'not-an-address',
            'linkedin_url' => 'https://linkedin.com.example.test/a',
            'github_url' => 'https://github.com@outside.example.test/a',
            'gitlab_url' => 'https://outside.example.test/gitlab.com',
            'website_url' => 'ftp://example.test',
            'additional_professional_links' => ['https://example.test/', 'mailto:careers@example.test'],
        ])->assertUnprocessable()->assertJsonValidationErrors([
            'preferred_locale', 'email', 'linkedin_url', 'github_url', 'gitlab_url',
            'website_url', 'additional_professional_links.1',
        ]);
        $this->getJson(self::API.'/profile')->assertOk()->assertJsonPath('data.profile.preferred_locale', 'lt')
            ->assertJsonPath('data.profile.github_url', $contacts['github_url']);
    }

    public function test_professional_text_preserves_unicode_at_the_limit_and_rejects_longer_text(): void
    {
        Sanctum::actingAs($this->seeker());
        $headline = str_repeat('Ž', 150);
        $summary = str_repeat('ę', 5000);
        $this->patchJson(self::API.'/profile', ['headline' => $headline, 'professional_summary' => $summary])
            ->assertOk()->assertJsonPath('data.profile.headline', $headline)->assertJsonPath('data.profile.professional_summary', $summary);
        $this->patchJson(self::API.'/profile', ['headline' => $headline.'Z', 'professional_summary' => $summary.'Z'])
            ->assertUnprocessable()->assertJsonValidationErrors(['headline', 'professional_summary']);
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

    public function test_work_cards_return_the_selected_location_type_and_skills(): void
    {
        $type = JobType::factory()->create(['name' => 'Part-time']);
        $skill = Skill::factory()->create(['name' => 'Applied statistics']);
        $county = $this->geographicRegion('LT', 'LT-VL', 'Vilniaus apskritis');
        $city = $this->geographicCity($county, 'Vilnius');
        Sanctum::actingAs($this->seeker());
        $fields = [
            'company_name' => 'Studio', 'job_title' => 'Research engineer',
            'employment_type' => $type->id, 'country_code' => 'LT', 'city_id' => $city->id,
            'skills' => [$skill->id], 'description' => str_repeat('ž', 5000),
        ];
        $this->entry('work', $fields)->assertUnprocessable()->assertJsonValidationErrors(['start_date']);
        $id = $this->entry('work', $fields + ['start_date' => '2025-01-02', 'end_date' => '2025-01-02'])
            ->assertCreated()->assertJsonPath('data.details.employment_type', $type->id)
            ->assertJsonPath('data.details.employment_type_id', $type->id)
            ->assertJsonPath('data.details.skills', [$skill->id])
            ->assertJsonPath('data.details.city', 'Vilnius')
            ->assertJsonPath('data.details.region_id', $county->id)
            ->assertJsonPath('data.employment_type_label', 'Part-time')
            ->json('data.id');
        $this->getJson(self::API.'/profile/entries?type=work')
            ->assertOk()->assertJsonPath('data.0.skills.0.name', $skill->name)
            ->assertJsonPath('data.0.employment_type_label', 'Part-time');
        $this->patchJson(self::API.'/profile/entries/'.$id, ['data' => ['end_date' => '2025-01-01']])
            ->assertUnprocessable()->assertJsonValidationErrors(['end_date']);
        $this->patchJson(self::API.'/profile/entries/'.$id, ['data' => ['description' => str_repeat('ž', 5001)]])
            ->assertUnprocessable()->assertJsonValidationErrors(['description']);
        $this->patchJson(self::API.'/profile/entries/'.$id, ['data' => ['company_name' => str_repeat('ž', 151), 'job_title' => str_repeat('ž', 151)]])
            ->assertUnprocessable()->assertJsonValidationErrors(['company_name', 'job_title']);
        $this->patchJson(self::API.'/profile/entries/'.$id, ['data' => ['country_code' => 'LV', 'city_id' => $city->id]])
            ->assertUnprocessable()->assertJsonValidationErrors(['city_id']);
        $this->patchJson(self::API.'/profile/entries/'.$id, ['data' => ['skills' => [999999]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['skills.0']);
        $this->patchJson(self::API.'/profile/entries/'.$id, ['data' => ['currently_working' => true]])
            ->assertOk()->assertJsonPath('data.details.end_date', null);
    }

    public function test_a_timeline_move_across_pages_keeps_unrelated_explicit_positions(): void
    {
        $candidate = $this->seeker();
        $positions = array_map(fn (int $rank) => ProfileEntry::factory()->for($candidate)
            ->create(['type' => 'work', 'sort_order' => $rank * 10]), range(1, 26));
        Sanctum::actingAs($candidate);
        $move = ['ids' => [$positions[25]->id, $positions[24]->id]];
        $this->putJson(self::API.'/profile/experience/order', $move)->assertOk();
        $this->getJson(self::API.'/profile/entries?type=work')->assertOk()
            ->assertJsonPath('data.24.id', $positions[25]->id)
            ->assertJsonPath('data.0.sort_order', 10)
            ->assertJsonPath('data.24.sort_order', 250);
        $this->getJson(self::API.'/profile/entries?type=work&page=2')->assertOk()
            ->assertJsonPath('data.0.id', $positions[24]->id)
            ->assertJsonPath('data.0.sort_order', 260);
        $this->putJson(self::API.'/profile/experience/order', $move)->assertOk();
        $this->assertSame(250, $positions[25]->fresh()->sort_order);
    }

    public function test_timeline_materializes_legacy_dates_before_reordering_selected_entries(): void
    {
        $candidate = $this->seeker();
        $work = ProfileEntry::factory()->for($candidate)->state(['type' => 'work']);
        $first = $work->create(['sort_order' => 20, 'data' => ['title' => 'Explicit entry']]);
        $current = $work->create(['data' => ['title' => 'Current entry', 'current' => true, 'starts_at' => '2020-01-01']]);
        $recent = $work->create(['data' => ['title' => 'Recent entry', 'current' => false, 'starts_at' => '2024-01-01']]);
        $past = $work->create(['data' => ['title' => 'Past entry', 'current' => false, 'starts_at' => '2020-01-01']]);

        Sanctum::actingAs($candidate);
        $this->putJson(self::API.'/profile/experience/order', ['ids' => [$recent->id, $current->id]])->assertOk();
        $entries = $this->getJson(self::API.'/profile/entries?type=work')->assertOk()->json('data');

        self::assertSame([$first->id, $recent->id, $current->id, $past->id], array_column($entries, 'id'));
        self::assertSame([0, 1, 2, 3], array_column($entries, 'sort_order'));
        self::assertSame($past->updated_at->toISOString(), $past->fresh()->updated_at->toISOString());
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

    public function test_education_supports_the_institution_name_and_validates_the_period_and_city(): void
    {
        Sanctum::actingAs($this->seeker());
        $county = $this->geographicRegion('LT', 'LT-VL', 'Vilniaus apskritis');
        $city = $this->geographicCity($county, 'Vilnius');
        $education = [
            'institution_name' => str_repeat('Ė', 200), 'degree' => 'BSc', 'field_of_study' => 'Design',
            'qualification' => 'Systems design', 'start_date' => '2023-09-01', 'end_date' => '2025-03-01',
            'country_code' => 'LT', 'city_id' => $city->id, 'description' => 'Accessible interfaces',
        ];
        $id = $this->entry('education', $education)->assertCreated()
            ->assertJsonPath('data.details.institution_name', $education['institution_name'])
            ->assertJsonPath('data.details.institution', $education['institution_name'])
            ->assertJsonPath('data.details.region_id', $county->id)->json('data.id');
        $url = self::API.'/profile/entries/'.$id;
        $this->patchJson($url, ['data' => ['end_date' => '2023-08-31']])->assertUnprocessable()->assertJsonValidationErrors(['end_date']);
        $this->patchJson($url, ['data' => ['currently_studying' => true]])->assertOk()->assertJsonPath('data.details.end_date', null);
        $this->entry('education', ['institution_name' => str_repeat('Ė', 201)] + $education)
            ->assertUnprocessable()->assertJsonValidationErrors(['institution_name']);
    }

    public function test_skills_accept_multiple_owned_evidence_links_and_clear_deleted_references(): void
    {
        $owner = $this->seeker();
        Sanctum::actingAs($this->seeker());
        $foreign = $this->entry('certificate', ['name' => 'Foreign', 'issuer' => 'Institute'])->json('data.id');
        Sanctum::actingAs($owner);
        $certificate = $this->entry('certificate', ['name' => 'Accessibility certificate', 'issuer' => 'Institute'])->assertCreated()->json('data.id');
        $second = $this->entry('certificate', ['name' => 'Language certificate', 'issuer' => 'Institute'])->assertCreated()->json('data.id');
        $portfolio = $this->entry('portfolio', ['title' => 'Design system', 'visibility' => 'private'])->assertCreated()->json('data.id');
        $skill = Skill::factory()->create();
        $details = [
            'skill_id' => $skill->id, 'proficiency_level' => 'advanced', 'years_of_experience' => 2.5,
            'last_used_at' => '2024-06-01', 'related_certifications' => [$certificate, $second], 'related_portfolio_items' => [$portfolio],
        ];
        $id = $this->entry('skill', $details)->assertCreated()->assertJsonPath('data.details.proficiency_level', 'advanced')
            ->assertJsonPath('data.details.related_certifications', [$certificate, $second])
            ->assertJsonPath('data.details.related_portfolio_items', [$portfolio])
            ->assertJsonPath('data.details.certificate_id', $certificate)
            ->assertJsonPath('data.evidence.0.title', 'Accessibility certificate')->json('data.id');
        $this->entry('skill', $details)->assertUnprocessable()->assertJsonValidationErrors(['skill_id']);
        $this->entry('skill', ['skill_id' => Skill::factory()->create()->id] + $details)->assertCreated();
        DB::enableQueryLog();
        try {
            $this->getJson(self::API.'/profile/entries?type=skill')->assertOk()
                ->assertJsonCount(2, 'data')->assertJsonCount(3, 'data.0.evidence')->assertJsonCount(3, 'data.1.evidence');
            $evidenceQueries = array_filter(DB::getQueryLog(), fn (array $query) => str_contains($query['query'], 'evidence_title'));
            $this->assertCount(1, $evidenceQueries);
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $path = self::API.'/profile/entries/'.$id;
        $this->patchJson($path, ['data' => ['related_certifications' => [$foreign]]])->assertUnprocessable()
            ->assertJsonValidationErrors(['related_certifications.0']);
        $this->patchJson($path, ['data' => ['related_portfolio_items' => [$second]]])->assertUnprocessable()
            ->assertJsonValidationErrors(['related_portfolio_items.0']);
        $this->patchJson($path, ['data' => ['related_certifications' => [$second, $second]]])->assertUnprocessable();
        $this->getJson(self::API.'/profile/entries?type=certificate&q=Accessibility')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $certificate);
        $this->getJson(self::API.'/profile/entries?type=certificate&q=Foreign')->assertOk()->assertJsonCount(0, 'data');
        $this->deleteJson(self::API.'/profile/entries/'.$certificate)->assertNoContent();
        $this->patchJson($path, ['data' => ['years_of_experience' => 3]])->assertOk()
            ->assertJsonPath('data.details.related_certifications', [$second])->assertJsonPath('data.details.certificate_id', $second);
        $this->patchJson($path, ['data' => ['certificate_id' => null]])->assertOk()
            ->assertJsonPath('data.details.related_certifications', []);
        $this->postJson('/api/skills', ['name' => 'Unreviewed skill'])->assertForbidden();
    }

    public function test_language_accepts_named_cefr_skills_and_rejects_duplicate_or_invalid_levels(): void
    {
        Sanctum::actingAs($this->seeker());
        $fields = [
            'language_code' => 'lt', 'proficiency_level' => 'native', 'speaking_level' => 'C2',
            'writing_level' => 'C1', 'reading_level' => 'C2', 'listening_level' => 'C1',
        ];
        $this->entry('language', $fields)->assertCreated()
            ->assertJsonPath('data.details.proficiency_level', 'native')->assertJsonPath('data.details.writing_level', 'C1')
            ->assertJsonPath('data.details.reading', 'C2');
        $this->entry('language', ['language_code' => 'LT'] + $fields)->assertUnprocessable()->assertJsonValidationErrors(['language_code']);
        $this->entry('language', ['language_code' => 'en', 'listening_level' => 'C3'] + $fields)
            ->assertUnprocessable()->assertJsonValidationErrors(['listening_level']);
    }

    public function test_professional_entry_labels_follow_the_requested_locale_without_changing_codes(): void
    {
        $skill = Skill::factory()->create(['name' => 'Testing']);
        $county = $this->geographicRegion('LT', 'LT-VL', 'Vilniaus apskritis');
        $county->country()->update(['labels' => json_encode(['lt' => 'Lietuva'])]);
        Sanctum::actingAs($this->admin());
        $this->patchJson('/api/v1/admin/references/skills/'.$skill->id, ['labels' => ['lt' => 'Testavimas']])->assertOk();
        $id = $this->reference('languages', 'en');
        ReferenceEntry::query()->where('id', $id)->update(['labels' => json_encode(['lt' => 'Anglų kalba'])]);

        Sanctum::actingAs($this->seeker());
        $this->entry('skill', ['skill_id' => $skill->id, 'proficiency_level' => 'advanced', 'years_of_experience' => 3.5])->assertCreated();
        $this->entry('education', ['institution_name' => 'Institute', 'country_code' => 'LT'])->assertCreated();
        $this->entry('language', ['language_code' => 'en', 'proficiency_level' => 'native', 'speaking_level' => 'B2'])->assertCreated();
        $locale = ['Accept-Language' => 'lt'];

        $this->getJson(self::API.'/profile/entries?type=skill', $locale)->assertOk()
            ->assertJsonPath('data.0.details.skill_id', $skill->id)->assertJsonPath('data.0.skills.0.name', 'Testavimas');
        $this->getJson(self::API.'/profile/entries?type=education', $locale)->assertOk()
            ->assertJsonPath('data.0.details.country_code', 'LT')->assertJsonPath('data.0.catalog_labels.country_code', 'Lietuva');
        $this->getJson(self::API.'/profile/entries?type=language', $locale)->assertOk()
            ->assertJsonPath('data.0.details.proficiency_level', 'native')
            ->assertJsonPath('data.0.catalog_labels.language_code', 'Anglų kalba')
            ->assertJsonPath('data.0.catalog_labels.proficiency_level', 'Gimtoji kalba')
            ->assertJsonPath('data.0.catalog_labels.speaking_level', 'B2');
    }

    public function test_certificates_and_portfolio_validate_files_urls_and_expiration(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->seeker());
        $certificate = ['name' => 'Qualification', 'issuer' => 'Institute', 'issue_date' => '2024-01-01'];
        $this->entry('certificate', ['expiration_date' => '2023-12-31'] + $certificate)
            ->assertUnprocessable()->assertJsonValidationErrors(['expiration_date']);
        $this->entry('certificate', ['credential_url' => 'file:///local-certificate.pdf'] + $certificate)
            ->assertUnprocessable()->assertJsonValidationErrors(['credential_url']);
        $pdf = UploadedFile::fake()->createWithContent('certificate.pdf', "%PDF-1.4\n%%EOF\n");
        $record = $this->entry('certificate', [
            'does_not_expire' => true, 'expiration_date' => '2023-12-31', 'certificate_file' => $pdf,
        ] + $certificate)->assertCreated()->assertJsonPath('data.details.expiration_date', null)
            ->assertJsonMissingPath('data.details.document_path')->json('data');
        $this->assertIsString($record['document_url']);
        $this->get($record['document_url'])->assertDownload('certificate.pdf');
        $text = UploadedFile::fake()->createWithContent('sample.pdf', 'An ordinary text document');
        $forged = new UploadedFile($text->getPathname(), 'sample.pdf', 'application/pdf', UPLOAD_ERR_OK, true);
        $this->entry('certificate', ['certificate_file' => $forged] + $certificate)
            ->assertUnprocessable()->assertJsonValidationErrors(['certificate_file']);
        $this->entry('portfolio', [
            'title' => 'Workspace', 'visibility' => 'private', 'repository_url' => 'file:///workspace', 'attachments' => [$forged],
        ])->assertUnprocessable()->assertJsonValidationErrors(['repository_url', 'attachments.0']);
        $this->entry('portfolio', ['title' => 'Workspace', 'visibility' => 'private', 'image' => UploadedFile::fake()->image('cover.png')->size(5121)])
            ->assertUnprocessable()->assertJsonValidationErrors(['image']);
        $skill = Skill::factory()->create();
        $this->entry('portfolio', [
            'title' => 'Workspace', 'visibility' => 'private', 'skills' => [$skill->id], 'project_url' => 'https://example.test/work',
        ])->assertCreated()->assertJsonPath('data.details.skills', [$skill->id])->assertJsonPath('data.skills.0.id', $skill->id);
        Sanctum::actingAs($this->seeker());
        $this->get($record['document_url'])->assertNotFound();
    }

    public function test_language_proficiency_keeps_the_existing_cefr_contract_and_respects_deactivation(): void
    {
        Sanctum::actingAs($this->seeker());
        $data = ['language_code' => 'lt', 'overall_level' => 'C1', 'speaking' => 'B2'];
        $id = $this->entry('language', $data)->assertCreated()
            ->assertJsonPath('data.details.proficiency', 'C1')->json('data.id');

        ReferenceEntry::query()->where(['kind' => 'language_levels', 'code' => 'c1'])->update(['active' => false]);
        $this->patchJson(self::API.'/profile/entries/'.$id, ['data' => ['speaking' => 'C2'] + $data])
            ->assertOk()->assertJsonPath('data.details.proficiency', 'C1');
        $this->entry('language', ['language_code' => 'en'] + $data)
            ->assertUnprocessable()->assertJsonValidationErrors(['overall_level']);
        $this->patchJson(self::API.'/profile/entries/'.$id, ['data' => ['speaking' => 'C1']])
            ->assertUnprocessable()->assertJsonValidationErrors(['speaking']);
    }

    public function test_profile_collections_preserve_all_choices_and_validate_the_last_item(): void
    {
        Sanctum::actingAs($this->seeker());
        $industries = array_map(fn (int $number) => $this->reference('industries', 'branch-'.$number), range(1, 31));
        $this->patchJson(self::API.'/preferences', ['preferred_industries' => $industries])
            ->assertOk()->assertJsonPath('data.preferred_industries', $industries);

        $links = array_map(fn (int $number) => 'https://example.test/work/'.$number, range(1, 12));
        $this->patchJson(self::API.'/profile', [
            'additional_professional_links' => $links,
            'industry_ids' => $industries,
        ])->assertOk();
        $this->getJson(self::API.'/profile')->assertOk()
            ->assertJsonPath('data.profile.additional_professional_links', $links)
            ->assertJsonPath('data.profile.industry_ids', $industries);
        $this->patchJson(self::API.'/profile', ['additional_professional_links' => [...$links, 'file:///private']])
            ->assertUnprocessable()->assertJsonValidationErrors('additional_professional_links.12');
        $cities = array_map(fn (int $number) => 'City '.$number, range(1, 31));
        $this->patchJson(self::API.'/profile', ['preferences' => ['cities' => $cities]])->assertOk();
        $this->patchJson(self::API.'/profile', ['preferences' => ['cities' => [...$cities, ['invalid']]]])
            ->assertUnprocessable()->assertJsonValidationErrors('preferences.cities.31');

        $ids = Skill::factory()->count(51)->create()->modelKeys();
        $this->postJson('/api/profile/skills', ['skills' => $ids])->assertOk()->assertJsonCount(51, 'skills');
        $this->postJson('/api/profile/skills', ['skills' => [...$ids, $ids[0]]])
            ->assertUnprocessable()->assertJsonValidationErrors('skills.51');
        $items = array_map(fn (int $number) => 'Released version '.$number, range(1, 51));
        $this->entry('work', [
            'company_name' => 'North Studio', 'job_title' => 'Engineer', 'start_date' => '2024-01-02',
            'achievements' => $items, 'skill_ids' => $ids,
        ])->assertCreated()->assertJsonPath('data.details.achievement_items', $items)
            ->assertJsonPath('data.details.skill_ids', $ids);
    }

    public function test_portfolio_attachments_can_be_added_across_multiple_edits_and_removed_together(): void
    {
        $disk = Storage::fake('local');
        Sanctum::actingAs($this->seeker());
        $file = fn (int $number) => UploadedFile::fake()->create('review-'.$number.'.pdf', 12, 'application/pdf');
        $entry = $this->entry('portfolio', [
            'title' => 'Application redesign', 'visibility' => 'private',
            'attachments' => array_map($file, range(1, 9)),
        ])->assertCreated()->assertJsonCount(9, 'data.assets')->json('data');
        $path = self::API.'/profile/entries/'.$entry['id'];
        $assets = $this->post($path, [
            '_method' => 'PATCH', 'data' => ['attachments' => [$file(10)]],
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonCount(10, 'data.assets')->json('data.assets');
        $this->get($assets[9]['url'])->assertDownload('review-10.pdf');
        $this->patchJson($path, ['data' => ['remove_asset_ids' => array_column($assets, 'id')]])
            ->assertOk()->assertJsonCount(0, 'data.assets');
        $this->assertSame([], $disk->allFiles('career-portfolio'));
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

    public function test_portfolio_photo_can_be_replaced_and_removed_independently_of_its_documents(): void
    {
        Storage::fake('local');
        $owner = $this->seeker();
        Sanctum::actingAs($owner);
        $image = UploadedFile::fake()->image('project.png', 14, 5);
        $file = UploadedFile::fake()->image('reference.png', 5, 6);
        $original = $file->getContent();
        $entry = $this->entry('portfolio', ['title' => 'Workshop', 'visibility' => 'private',
            'image' => $image, 'attachments' => [$file],
        ])->assertCreated()->json('data');
        $path = self::API.'/profile/entries/'.$entry['id'];
        $previous = $entry['assets'][0]['url'];
        $reference = $entry['assets'][1]['url'];
        $this->assertSame($original, $this->get($reference)->assertDownload('reference.png')->streamedContent());

        $changed = $this->post($path, ['_method' => 'PATCH', 'type' => 'portfolio', 'data_json' => '{}',
            'data' => ['image' => UploadedFile::fake()->image('new.png', 7, 9)],
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.details.title', 'Workshop')->json('data.assets');
        $photo = collect($changed)->sole('kind', 'image');
        $this->assertSame('new.webp', $photo['name']);
        $bytes = $this->get($photo['url'])->assertOk()->streamedContent();
        $this->assertSame([7, 9, IMAGETYPE_WEBP], array_slice(getimagesizefromstring($bytes), 0, 3));
        $this->get($previous)->assertNotFound();
        $this->patchJson($path, ['data' => ['remove_asset_ids' => [$photo['id']]]])->assertOk()->assertJsonCount(1, 'data.assets');
        $this->get($photo['url'])->assertNotFound();
        $this->assertSame($original, $this->get($reference)->assertDownload('reference.png')->streamedContent());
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
        $existing = ReferenceEntry::query()->where(compact('kind', 'code'))->first(['id'])?->getRawOriginal('id');
        if ($existing) {
            if ($parent !== null) {
                ReferenceEntry::query()->where('id', $existing)->update(['parent_id' => $parent]);
            }

            return $existing;
        }

        return ReferenceEntry::query()->insertGetId([
            'kind' => $kind, 'code' => $code, 'name' => ucfirst($code), 'parent_id' => $parent,
            'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
