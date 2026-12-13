<?php

namespace Tests\Feature\Users;

use App\Actions\Users\RemoveDemoRecords;
use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\Favorites\CandidateFavorite;
use App\Models\Jobs\JobListing;
use App\Models\Media\MediaAsset;
use App\Models\Media\MediaAttachment;
use App\Models\Settings\DeploymentDataLink;
use App\Models\Settings\PrivateImportRecord;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class RemoveDemoRecordsTest extends TestCase
{
    use RefreshDatabase;

    private function queue(string $model, array $row, string $source = 'fixture'): PrivateImportRecord
    {
        $raw = json_encode($row, JSON_THROW_ON_ERROR);
        $entity = (new $model)->getTable();
        $fingerprint = hash_hmac('sha256', $source."\0".$entity."\0".$raw, config('app.key'));

        return PrivateImportRecord::query()->forceCreate([
            'entity' => $entity, 'source' => $source, 'fingerprint' => $fingerprint,
            'encrypted_record' => $raw, 'created_at' => now(),
        ]);
    }

    private function demoEmployer(): User
    {
        return $this->employer(['email' => 'owner-1@demo.jobboard.test', 'is_demo' => true]);
    }

    private function link(Model $model): void
    {
        $attributes = $model->refresh()->getAttributes();
        $hashes = [];
        foreach ($attributes as $field => $value) {
            $hash = hash('sha256', json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION));
            $hashes[$field] = [$hash, $hash];
        }
        $identity = json_encode($model->getRawOriginal('created_at') ? [
            'id' => $model->id, 'created_at' => $model->getRawOriginal('created_at'),
        ] : [], JSON_THROW_ON_ERROR);
        DeploymentDataLink::query()->insert([
            'source' => 'fixture', 'table_name' => $model->getTable(),
            'source_key' => $identity, 'target_key' => $identity,
            'field_hashes' => json_encode($hashes, JSON_THROW_ON_ERROR),
        ]);
    }

    public function test_unchanged_legacy_cohort_requires_transfer_proof_for_every_user(): void
    {
        $this->freezeTime();
        $anchor = $this->demoEmployer();
        $anchor->company->update(['slug' => 'tech-corp']);
        $skills = Skill::factory()->count(2)->create();
        foreach (range(1, 20) as $index) {
            $owner = $this->employer(['email' => "owner$index@example.org"]);
            JobListing::factory()->count(2)->for($owner->company)->create();
            $this->link($owner);
        }
        foreach (range(1, 10) as $index) {
            $candidate = $this->seeker(['email' => "candidate$index@example.net"]);
            $candidate->skills()->attach($skills);
            $this->link($candidate);
        }
        $action = app(RemoveDemoRecords::class);
        $plan = $action->handle();
        $this->assertSame(30, $plan['legacy']);
        $candidate->forceFill(['password' => 'changed-by-user'])->save();
        $this->assertSame(0, $action->handle()['legacy']);
        $this->artisan('users:remove-demo-records --apply --confirm='.$plan['confirmation'])->assertFailed();
        $this->assertModelExists($candidate);
        $this->assertModelExists($anchor);
    }

    public function test_cover_for_job_omitted_from_queue_requires_matching_source_and_synthetic_asset(): void
    {
        $demo = $this->demoEmployer();
        $job = JobListing::factory()->for($demo->company)->create();
        $asset = MediaAsset::query()->create([
            'code' => 'studio-software', 'synthetic' => true, 'name' => 'Sample', 'path' => 'sample.jpg',
            'size_bytes' => 100, 'width' => 10, 'height' => 10, 'sha256' => hash('sha256', 'sample'),
            'mime' => 'image/jpeg', 'source' => 'test', 'license' => 'test',
        ]);
        $attrs = [
            'id' => 83, 'attachable_id' => $job->id, 'attachable_type' => $job->getMorphClass(),
            'slot' => MediaAttachment::COVER, 'media_asset_id' => $asset->id,
        ];
        $cover = $this->queue(MediaAttachment::class, $attrs);
        $other = $this->queue(MediaAttachment::class, $attrs, 'another-source');
        $action = app(RemoveDemoRecords::class);
        $this->assertSame(0, $action->handle()['queued']);
        $this->link($job);
        $this->assertSame(1, $action->handle()['queued']);
        $asset->update(['synthetic' => false]);
        $this->assertSame(0, $action->handle()['queued']);
        $asset->update(['synthetic' => true]);
        $action->handle($action->handle()['confirmation']);
        $this->assertModelMissing($cover);
        $this->assertModelExists($other);
        $this->assertModelExists($asset);
    }

    public function test_command_defaults_to_preview_protects_real_accounts_and_requires_exact_confirmation(): void
    {
        $admin = $this->admin(attributes: ['is_demo' => true, 'email' => 'owner-2@demo.jobboard.test']);
        $real = $this->seeker(['email' => 'candidate-1@demo.jobboard.test']);
        $unverified = $this->seeker(['is_demo' => true, 'email' => 'unrecognized@example.com']);
        $demo = $this->demoEmployer();
        $job = JobListing::factory()->for($demo->company)->create();
        $candidate = $this->seeker(['is_demo' => true, 'email' => 'candidate-2@demo.jobboard.test']);
        $application = Application::factory()->create(['user_id' => $candidate->id, 'job_id' => $job->id]);
        $this->artisan('users:remove-demo-records')->assertSuccessful();
        $this->artisan('users:remove-demo-records --apply')->assertExitCode(2);
        $action = app(RemoveDemoRecords::class);
        $plan = $action->handle();
        $this->assertSame(2, $plan['active']['users']);
        $this->assertSame(1, $plan['active']['applications']);
        $this->assertStringNotContainsString($demo->email, json_encode($plan, JSON_THROW_ON_ERROR));
        $this->assertModelExists($demo);
        $this->artisan('users:remove-demo-records --apply --confirm='.$plan['confirmation'])->assertSuccessful();
        foreach ([$demo, $candidate, $demo->company, $job, $application] as $removed) {
            $this->assertModelMissing($removed);
        }
        foreach ([$admin, $real, $unverified] as $protected) {
            $this->assertModelExists($protected);
        }
        $this->assertSame(0, $action->handle()['active']['users']);
    }

    public function test_cross_account_favorite_and_real_application_block_cascades_and_invalidate_previous_plan(): void
    {
        $demo = $this->demoEmployer();
        $job = JobListing::factory()->for($demo->company)->create();
        $action = app(RemoveDemoRecords::class);
        $confirmation = $action->handle()['confirmation'];
        $candidate = $this->seeker();
        $application = Application::factory()->create(['user_id' => $candidate->id, 'job_id' => $job->id]);
        CandidateFavorite::query()->create(['job_id' => $job->id, 'user_id' => $candidate->id]);
        $plan = $action->handle();
        $this->assertNull($plan['confirmation']);
        $this->assertSame(1, $plan['blocked']['candidate_favorites']);
        $this->assertSame(1, $plan['blocked']['applications']);
        $this->artisan('users:remove-demo-records --apply --confirm='.$confirmation)->assertFailed();
        $this->assertModelExists($demo);
        $this->assertModelExists($candidate);
        $this->assertModelExists($application);
    }

    public function test_import_graph_is_scoped_to_its_source_and_morph_type_and_never_uses_live_ids(): void
    {
        $real = $this->seeker();
        $id = $real->id;
        $pending = [
            $this->queue(User::class, ['id' => $id, 'is_demo' => 1, 'role' => 'employer', 'email' => 'owner-1@demo.jobboard.test']),
            $this->queue(Company::class, ['id' => 19, 'user_id' => $id]),
            $this->queue(JobListing::class, ['id' => 27, 'company_id' => 19]),
            $this->queue(MediaAttachment::class, ['id' => 35, 'attachable_id' => 27, 'attachable_type' => (new JobListing)->getMorphClass()]),
            $this->queue(User::class, ['id' => 80, 'is_demo' => 1, 'is_admin' => 1, 'admin_level' => 'translator', 'name' => 'Demo Translator', 'email' => 'translator@demo.jobboard.test']),
        ];
        $protected = [
            $this->queue(Company::class, ['id' => 19, 'user_id' => $id], 'different-source'),
            $this->queue(User::class, ['id' => 44, 'is_demo' => 0, 'is_admin' => 1, 'admin_level' => 'owner']),
            $this->queue(MediaAttachment::class, ['id' => 36, 'attachable_id' => 27, 'attachable_type' => (new Company)->getMorphClass()]),
            $this->queue(Application::class, ['id' => 31, 'user_id' => 44, 'job_id' => 27]),
        ];
        $action = app(RemoveDemoRecords::class);
        $plan = $action->handle();
        $this->assertSame(count($pending), $plan['queued']);
        $this->assertSame(count($protected), array_sum($plan['queue_keep']));
        $this->assertTrue($action->handle($plan['confirmation'])['applied']);
        foreach ($pending as $record) {
            $this->assertModelMissing($record);
        }
        foreach ([$real, ...$protected] as $record) {
            $this->assertModelExists($record);
        }
        $this->assertSame(0, $action->handle()['queued']);
    }

    public function test_collision_in_private_import_keeps_both_accounts_and_dependents(): void
    {
        $this->queue(User::class, ['id' => 7, 'role' => 'seeker', 'is_demo' => 1, 'email' => 'candidate-1@demo.jobboard.test']);
        $this->queue(User::class, ['id' => 7, 'role' => 'seeker', 'is_demo' => 0]);
        $this->queue(Company::class, ['id' => 80, 'user_id' => 7]);
        $this->assertSame(0, app(RemoveDemoRecords::class)->handle()['queued']);
    }

    public function test_forged_import_fingerprint_rejects_apply_before_any_change(): void
    {
        $demo = $this->demoEmployer();
        $record = $this->queue(User::class, ['id' => 7, 'role' => 'seeker', 'is_demo' => 1, 'email' => 'candidate-1@demo.jobboard.test']);
        $action = app(RemoveDemoRecords::class);
        $token = $action->handle()['confirmation'];
        $record->forceFill(['fingerprint' => str_repeat('0', 64)])->save();
        try {
            $action->handle($token);
            $this->fail('Invalid HMAC was accepted');
        } catch (DomainException) {
            $this->assertModelExists($demo);
            $this->assertModelExists($record);
        }
    }
}
