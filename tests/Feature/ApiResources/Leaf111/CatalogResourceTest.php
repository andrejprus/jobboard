<?php

namespace Tests\Feature\ApiResources\Leaf111;

use App\Models\Audit\AuditLog;
use App\Models\Jobs\JobListing;
use App\Models\Localization\TranslationVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CatalogResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_representations_emit_unlocalized_iso_dates_and_hide_moderation_metadata(): void
    {
        $owner = $this->employer();
        $instant = '2026-01-02T03:04:05+00:00';
        $job = JobListing::factory()->for($owner->company)->create([
            'created_at' => $instant,
            'moderation_note' => 'Internal fixture',
        ]);
        foreach ([
            ['/api/jobs/'.$job->slug, 'data'],
            ['/api/v1/public/jobs/'.$job->slug, 'data'],
            ['/api/v1/public/jobs', 'data.0'],
            ['/api/v1/public/companies/'.$owner->company->slug, 'data.jobs.0'],
        ] as [$path, $prefix]) {
            $this->getJson($path, ['Accept-Language' => 'fr'])
                ->assertOk()
                ->assertJsonPath($prefix.'.posted_at', $instant)
                ->assertJsonPath($prefix.'.created_at', $instant)
                ->assertJsonMissingPath($prefix.'.moderation_note')
                ->assertJsonMissingPath($prefix.'.moderated_by');
        }
    }

    public function test_employer_job_history_excludes_audit_entries_marked_sensitive(): void
    {
        $owner = $this->employer();
        $stranger = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        $fields = [
            'actor_id' => $owner->id,
            'subject_type' => $job->getMorphClass(),
            'subject_id' => $job->id,
            'action' => 'job.updated',
        ];
        AuditLog::factory()->create([...$fields, 'meta' => ['fields' => ['title']]]);
        AuditLog::factory()->create([...$fields, 'meta' => ['sensitive' => true, 'reason' => 'Private fixture']]);

        $path = '/api/v1/employer/jobs/'.$job->id;
        $this->actingAs($owner)->getJson($path)
            ->assertOk()
            ->assertJsonCount(1, 'data.history')
            ->assertJsonPath('data.history.0.meta.fields', ['title'])
            ->assertJsonMissingPath('data.history.0.ip')
            ->assertJsonMissingPath('data.history.0.user_agent');
        $this->actingAs($stranger)->getJson($path)->assertForbidden();
    }

    public function test_admin_translation_versions_emit_iso_dates_and_keep_public_translation_metadata_private(): void
    {
        $actor = $this->admin();
        TranslationVersion::query()->insert([
            'locale' => 'fr',
            'version' => 1,
            'actor_id' => $actor->id,
            'entries' => '{"navigation.jobs":"Emplois"}',
            'created_at' => '2026-01-02 03:04:05',
        ]);

        $this->actingAs($actor)->getJson('/api/v1/admin/translations/fr')
            ->assertOk()
            ->assertJsonPath('data.versions.0.created_at', '2026-01-02T03:04:05+00:00')
            ->assertJsonPath('data.versions.0.actor_id', $actor->id);
        $this->getJson('/api/v1/public/translations/fr')
            ->assertOk()
            ->assertHeader('Content-Language', 'fr')
            ->assertExactJson(['data' => ['locale' => 'fr', 'version' => 1, 'entries' => ['navigation.jobs' => 'Emplois']]]);
    }
}
