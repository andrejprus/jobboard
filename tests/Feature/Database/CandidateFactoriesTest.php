<?php

namespace Tests\Feature\Database;

use App\Models\CandidateProfiles\Profile;
use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\Resumes\Resume;
use App\Models\Resumes\ResumeGrant;
use App\Models\Resumes\ResumeVersion;
use App\Models\SavedSearches\SavedSearch;
use App\Models\Skills\Skill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class CandidateFactoriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_candidate_factories_attach_valid_entries_and_searches_to_the_same_owner(): void
    {
        $profile = Profile::factory()->create();
        $candidate = $profile->user;
        $skill = Skill::factory()->create();
        $entries = ProfileEntry::factory()->for($candidate);
        $entries->create();
        $entries->education()->create();
        $certificate = $entries->certificate()->create();
        $portfolio = $entries->portfolio()->create();
        $language = $entries->language('en', 'English')->create(['data->certificate_id' => $certificate->id]);
        $skillEntry = $entries->skill($skill)->create(['data->portfolio_id' => $portfolio->id]);
        $search = SavedSearch::factory()->for($candidate)->create();

        $this->assertTrue($candidate->isSeeker());
        $this->assertTrue($candidate->careerProfile->is($profile));
        $this->assertTrue($search->user->is($candidate));
        $this->assertSame($certificate->id, $language->fresh()->data['certificate_id']);
        $this->assertSame($portfolio->id, $skillEntry->fresh()->data['portfolio_id']);
        $this->assertSame([$skill->id], $candidate->skills()->pluck((new Skill)->getQualifiedKeyName())->all());
        $this->assertSame(
            ['certificate', 'education', 'language', 'portfolio', 'skill', 'work'],
            $candidate->careerEntries()->orderBy('type')->pluck('type')->all(),
        );

        Sanctum::actingAs($candidate);
        $this->getJson('/api/v1/candidate/profile/entries?type=skill')->assertOk()
            ->assertJsonPath('data.0.details.skill_id', $skill->id);
        $this->getJson('/api/v1/candidate/saved-searches')->assertOk()
            ->assertJsonPath('data.0.title', $search->title);
    }

    public function test_resume_factories_preserve_version_history_and_company_grants(): void
    {
        $resume = Resume::factory()->discoverable()->create();
        [$first, $second] = ResumeVersion::factory()->for($resume)->count(2)
            ->sequence(['version' => 1], ['version' => 2])->create()->all();
        $grant = ResumeGrant::factory()->for($first, 'version')->create();

        $this->assertTrue($resume->owner->isSeeker());
        $this->assertTrue($grant->company->user->isEmployer());
        $this->assertTrue($grant->version->is($first));
        $this->assertSame([$second->id, $first->id], $resume->versions->modelKeys());
        $this->assertSame([$grant->id], $resume->grants->modelKeys());
        $this->assertTrue(ResumeGrant::query()->availableTo($grant->company, $resume->user_id)->exists());
        $this->assertFalse(ResumeGrant::query()->availableTo($this->employer()->company)->exists());

        $standaloneGrant = ResumeGrant::factory()->create();
        $this->assertTrue(ResumeGrant::query()->availableTo($standaloneGrant->company)->whereKey($standaloneGrant->id)->exists());
    }
}
