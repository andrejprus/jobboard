<?php

namespace Tests\Feature\JobCategories;

use App\Actions\JobCategories\WriteReference;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class ProfessionCertificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_certificate_evidence_is_localized_separate_from_private_files_and_respects_expiry_and_education_access(): void
    {
        Sanctum::actingAs($this->admin());
        $writer = app(WriteReference::class);
        $cert = $writer->run('certifications', null, ['name' => 'Cloud architecture', 'labels' => ['de' => 'Cloud-Architektur']]);
        $optional = $writer->run('certifications', null, ['name' => 'Project planning', 'labels' => ['de' => 'Projektplanung']]);
        $employer = $this->employer();
        $candidate = $this->seeker();
        $job = JobListing::factory()->published()->for($employer->company)->create(['title' => 'Cloud engineer']);
        $skill = Skill::factory()->create();
        $job->skills()->sync([$skill->id]);
        $candidate->skills()->sync([$skill->id]);
        $form = $job->jobFormDetails()->updateOrCreate([], ['data' => [
            'required_certification_ids' => [$cert->id], 'preferred_certification_ids' => [$optional->id],
        ]]);
        $headers = ['Accept-Language' => 'de'];
        $this->getJson('/api/v1/public/jobs/'.$job->slug, $headers)->assertOk()
            ->assertJsonPath('data.form.certifications.0.name', 'Cloud-Architektur')
            ->assertJsonPath('data.form.certifications.1.name', 'Projektplanung');
        $this->assertSame(2, $form->certifications()->count());
        Sanctum::actingAs($candidate);
        $record = ['name' => 'ACME Cloud', 'issuer' => 'Demo', 'credential_id' => 'private-number', 'issue_date' => '2023-02-01'];
        $entry = static fn (array $data) => ['type' => 'certificate', 'data' => $data + $record];
        $profile = '/api/v1/candidate/profile/entries';
        $this->postJson($profile, $entry(['certification_id' => $cert->id, 'does_not_expire' => true]))->assertCreated()
            ->assertJsonPath('data.details.certification_id', $cert->id);
        $this->postJson($profile, $entry(['name' => 'Expired', 'certification_id' => $optional->id, 'expiration_date' => '2023-12-01']))->assertCreated();
        $wrong = $writer->run('professions', null, ['name' => 'Database engineer']);
        $this->postJson($profile, $entry(['certification_id' => $wrong->id]))->assertUnprocessable();
        Sanctum::actingAs($employer);
        $directory = '/api/v1/employer/candidate-search?certification_id=';
        $detail = '/api/v1/employer/candidates/'.$candidate->id;
        $this->getJson($directory.$cert->id)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($directory.$optional->id)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($directory.$wrong->id)->assertUnprocessable()->assertJsonValidationErrors('certification_id');
        $this->postJson('/api/v1/employer/saved-searches', ['name' => 'Cloud credential',
            'filters' => ['certification_id' => $cert->id]])->assertCreated()->assertJsonPath('data.filters.certification_id', $cert->id);
        $this->getJson($detail, $headers)->assertOk()->assertJsonPath('data.history.0.catalog_labels.certification_id', 'Cloud-Architektur')
            ->assertJsonMissing(['credential_id' => 'private-number']);
        $url = '/api/v1/employer/jobs/'.$job->id.'/matches';
        $this->getJson($url, $headers)->assertOk()->assertJsonMissing(['credential_id' => 'private-number'])
            ->assertJsonPath('candidates.data.0.matching.criteria.required_certifications.matched', ['Cloud-Architektur'])
            ->assertJsonPath('candidates.data.0.matching.criteria.preferred_certifications.matched', []);
        $candidate->settings()->updateOrCreate([], ['data' => ['field_visibility' => ['education' => 'private']]]);
        $this->getJson($url, $headers)->assertOk()->assertJsonCount(1, 'candidates.data')
            ->assertJsonMissingPath('candidates.data.0.matching.criteria.required_certifications')
            ->assertJsonMissingPath('candidates.data.0.matching.criteria.preferred_certifications');
        $this->getJson($directory.$cert->id)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($detail, $headers)->assertOk()->assertJsonCount(0, 'data.history');
        ReferenceEntry::query()->whereKey($cert->id)->update(['active' => false]);
        $this->getJson($directory.$cert->id)->assertUnprocessable()->assertJsonValidationErrors('certification_id');
        $this->getJson('/api/v1/public/jobs/'.$job->slug, $headers)->assertOk()
            ->assertJsonCount(1, 'data.form.certifications')->assertJsonPath('data.form.required_certification_ids', []);
        $form->update(['data' => []]);
        $this->assertSame(0, $form->certifications()->count());
    }

    public function test_standalone_current_certificates_match_privately_and_never_expose_revoked_or_expired_records(): void
    {
        Sanctum::actingAs($this->admin());
        $cert = app(WriteReference::class)->run('certifications', null, ['name' => 'Project management']);
        $employer = $this->employer();
        $jobs = [];
        foreach (['required', 'preferred'] as $index => $priority) {
            $job = JobListing::factory()->published()->for($employer->company)->create([
                'title' => 'Project manager', 'published_at' => now()->subDays(6 - $index),
            ]);
            $job->jobFormDetails()->updateOrCreate([], ['data' => [$priority.'_certification_ids' => [$cert->id]]]);
            $jobs[] = $job->id;
        }
        JobListing::factory()->published()->for($employer->company)->create();
        $candidates = [];
        foreach ([[], ['expires_at' => today()->subDay()->toDateString()], ['issued_at' => today()->addDay()->toDateString()]] as $change) {
            $candidate = $this->seeker();
            $candidate->careerEntries()->create(['type' => 'certificate', 'data' => $change + [
                'name' => 'Private exam', 'certification_id' => $cert->id, 'issuer' => 'Demo',
            ]]);
            $candidates[] = $candidate;
        }
        $current = $candidates[0];
        $url = '/api/v1/employer/jobs/'.$jobs[0].'/matches';
        Sanctum::actingAs($employer);
        $this->getJson($url)->assertOk()->assertJsonCount(1, 'candidates.data')->assertJsonPath('candidates.data.0.id', $current->id)
            ->assertJsonMissing(['name' => 'Private exam']);
        $current->settings()->updateOrCreate([], ['data' => ['field_visibility' => ['education' => 'private']]]);
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'candidates.data');
        Sanctum::actingAs($current);
        $recommendations = '/api/v1/candidate/recommendations';
        $this->assertSame($jobs, $this->getJson($recommendations)->assertOk()->json('data.*.id'));
        ReferenceEntry::query()->whereKey($cert->id)->update(['active' => false]);
        // With no usable preferences left, the existing recent-jobs fallback is preserved.
        $this->getJson($recommendations)->assertOk()->assertJsonCount(3, 'data');
    }

    public function test_active_required_skill_beats_a_more_recent_preference_and_replacement_updates_the_ranking(): void
    {
        $company = $this->employer()->company;
        $skill = Skill::factory()->create();
        $candidate = $this->seeker();
        $candidate->skills()->attach($skill);
        Sanctum::actingAs($candidate);
        $jobs = [];
        foreach (['required', 'preferred'] as $index => $priority) {
            $job = JobListing::factory()->published()->for($company)->create(['published_at' => now()->subDays(6 - $index)]);
            $job->skills()->attach($skill);
            $job->jobFormDetails()->updateOrCreate([], ['data' => [$priority.'_skill_ids' => [$skill->id]]]);
            $jobs[] = $job;
        }
        $url = '/api/v1/candidate/recommendations';
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.id', $jobs[0]->id);
        $jobs[0]->jobFormDetails()->firstOrFail()->update(['data' => ['preferred_skill_ids' => [$skill->id]]]);
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.id', $jobs[1]->id);
    }

    public function test_required_skill_is_distinguished_from_a_preference_without_excluding_another_qualification(): void
    {
        $employer = $this->employer();
        $job = JobListing::factory()->published()->for($employer->company)->create();
        [$required, $optional] = Skill::factory()->count(2)->create();
        $job->jobFormDetails()->updateOrCreate([], ['data' => [
            'required_skill_ids' => [$required->id], 'preferred_skill_ids' => [$optional->id],
        ]]);
        $job->skills()->sync([$required->id, $optional->id]);
        $better = $this->seeker();
        $better->update(['name' => 'Zed']);
        $better->skills()->sync([$required->id]);
        $second = $this->seeker();
        $second->update(['name' => 'Alice']);
        $second->skills()->sync([$optional->id]);
        Sanctum::actingAs($employer);
        $result = $this->getJson('/api/v1/employer/jobs/'.$job->id.'/matches')->assertOk()->assertJsonCount(2, 'candidates.data')
            ->assertJsonPath('candidates.data.0.id', $better->id)
            ->assertJsonPath('candidates.data.1.id', $second->id);
        $this->assertGreaterThan($result->json('candidates.data.1.matching.criteria.skills.score'), $result->json('candidates.data.0.matching.criteria.skills.score'));
    }
}
