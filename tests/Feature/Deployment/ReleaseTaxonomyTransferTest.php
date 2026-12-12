<?php

namespace Tests\Feature\Deployment;

use App\Actions\JobCategories\WriteReference;
use App\Models\CandidateProfiles\Profile;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Models\Jobs\JobSkill;
use App\Models\JobCategories\JobType;
use App\Models\Resumes\ResumeVersion;
use App\Models\Settings\UserSetting;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ReleaseTaxonomyTransferTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        require_once base_path('tools/deployment/merge-release-data.php');
    }

    private function merge(string $model, array $row, array $references): array
    {
        return mergeDeploymentData(app(Connection::class), [
            'source' => 'release-taxonomy-test',
            'ids' => $references,
            'tables' => [(new $model)->getTable() => [$row]],
        ], storage_path('app/private'));
    }

    public function test_a_change_of_category_cannot_commit_without_compatible_job_details(): void
    {
        $current = Category::factory()->create();
        $next = Category::factory()->create();
        $job = JobListing::factory()->published()->for($current)->make();
        $ids = [
            $current->getTable() => [$current->id => $current->id, $next->id => $next->id],
            $job->company()->getRelated()->getTable() => [$job->company_id => $job->company_id],
            $job->jobType()->getRelated()->getTable() => [$job->job_type_id => $job->job_type_id],
        ];
        $row = ['id' => $job->company_id] + $job->getAttributes();
        $payload = ['source' => 'category-transfer', 'ids' => $ids, 'tables' => [
            $job->getTable() => [$row],
            (new JobFormDetails)->getTable() => [['job_id' => $row['id'], 'data' => json_encode(['category_id' => $current->id])]],
        ]];
        $merge = static fn (array $input): array => mergeDeploymentData(app(Connection::class), $input, storage_path('app/private'));
        $this->assertSame(2, $merge($payload)['inserted']);
        $saved = JobListing::query()->where('slug', $job->slug)->sole();
        $payload['tables'][$job->getTable()][0]['category_id'] = $next->id;

        try {
            $merge($payload);
            $this->fail('A partially updated job was committed.');
        } catch (\DeploymentDataConflict $conflict) {
            $this->assertSame('occupation-category', $conflict->getMessage());
        }
        $this->assertSame($current->id, $saved->refresh()->category_id);
        $payload['tables'][(new JobFormDetails)->getTable()][0]['data'] = json_encode(['category_id' => $next->id]);
        $this->assertSame(2, $merge($payload)['updated']);
        $this->assertSame($next->id, $saved->refresh()->category_id);
        $this->assertSame($next->id, $saved->jobFormDetails()->sole()->data['category_id']);
    }

    public function test_a_skill_arriving_after_the_job_form_uses_its_required_priority(): void
    {
        $job = JobListing::factory()->published()->create();
        $skill = Skill::factory()->create();
        $job->jobFormDetails()->create(['data' => ['required_skill_ids' => [$skill->id]]]);
        $row = ['id' => $skill->id, 'job_listing_id' => $job->id, 'skill_id' => $skill->id, 'required' => false];
        $ids = [$job->getTable() => [$job->id => $job->id], $skill->getTable() => [$skill->id => $skill->id]];
        $this->assertSame(1, $this->merge(JobSkill::class, $row, $ids)['inserted']);
        $this->assertTrue((bool) $job->skills()->withPivot('required')->sole()->pivot->required);
    }

    public function test_private_delivery_consent_stays_in_its_installation_even_on_an_explicit_transfer(): void
    {
        $user = $this->seeker();
        $source = ['search_digest' => 'weekly', 'search_digest_since' => 100, 'search_digest_address' => 'source'];
        $server = ['search_digest' => 'daily', 'search_digest_since' => 200, 'search_digest_address' => 'target'];
        $ids = [$user->getTable() => [$user->id => $user->id]];
        $payload = ['user_id' => $user->id, 'data' => json_encode($source + ['notify_messages' => true])];
        $payload['id'] = $user->id;
        $this->assertSame(1, $this->merge(UserSetting::class, $payload, $ids)['inserted']);
        $settings = $user->settings()->sole();
        $this->assertSame(['notify_messages' => true], $settings->data);
        $settings->forceFill(['data' => $settings->data + $server])->save();
        $payload['data'] = json_encode($source + ['notify_messages' => false]);
        $this->assertSame(1, $this->merge(UserSetting::class, $payload, $ids)['updated']);
        $this->assertEquals($server + ['notify_messages' => false], $settings->refresh()->data);
        $this->assertSame(1, $this->merge(UserSetting::class, $payload, $ids)['unchanged']);
    }

    public function test_certificates_and_skill_priorities_follow_mapped_ids_and_reject_unavailable_data(): void
    {
        $job = JobListing::factory()->published()->create();
        $skill = Skill::factory()->create();
        $job->skills()->sync([$skill->id]);
        $cert = app(WriteReference::class)->run('certifications', null, ['name' => 'Cloud architecture']);
        $cert = ReferenceEntry::query()->findOrFail($cert->id);
        $ids = [$job->getTable() => [$job->id => $job->id], $cert->getTable() => [$cert->id => $cert->id],
            $skill->getTable() => [$skill->id => $skill->id]];
        $form = ['required_certification_ids' => [$cert->id], 'required_skill_ids' => [$skill->id]];
        $row = ['job_id' => $job->id, 'data' => json_encode($form)];
        $cert->forceFill(['active' => false])->save();
        $this->assertSame(1, $this->merge(JobFormDetails::class, $row, $ids)['conflicts']);
        $this->assertFalse($job->jobFormDetails()->exists());
        $cert->forceFill(['active' => true])->save();
        $this->assertSame(1, $this->merge(JobFormDetails::class, $row, $ids)['inserted']);
        $this->assertTrue($job->jobFormDetails()->sole()->certifications()->sole()->is($cert));
        $this->assertTrue((bool) $job->skills()->withPivot('required')->sole()->pivot->required);
        $this->assertSame(1, $this->merge(JobFormDetails::class, $row, $ids)['unchanged']);
    }

    public function test_an_unavailable_occupation_in_a_resume_version_is_rejected(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        deploymentCheckOccupations(app(Connection::class), (new ResumeVersion)->getTable(), [], [
            'content' => json_encode(['profession_code' => 'missing-profession']),
        ]);
    }

    public function test_profile_directory_uses_the_mapped_local_employment_type(): void
    {
        $user = $this->seeker();
        $source = JobType::factory()->create();
        $target = JobType::factory()->create();
        $row = ['id' => $user->id, 'user_id' => $user->id,
            'data' => json_encode(['job_preferences' => ['preferred_employment_types' => [$source->id]]]),
            'directory_employment_types' => json_encode([$source->id])];
        $this->assertSame(1, $this->merge(Profile::class, $row, [$user->getTable() => [$user->id => $user->id],
            $target->getTable() => [$source->id => $target->id]])['inserted']);
        $profile = Profile::query()->whereBelongsTo($user)->sole();
        $this->assertSame([$target->id], $profile->data['job_preferences']['preferred_employment_types']);
        $this->assertSame([$target->id], $profile->directory_employment_types);
    }
}
