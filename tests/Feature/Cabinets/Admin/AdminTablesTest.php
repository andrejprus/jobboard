<?php

namespace Tests\Feature\Cabinets\Admin;

use App\Enums\Identity\AdminLevel;
use App\Models\Audit\AuditLog;
use App\Models\Avatars\AvatarAsset;
use App\Models\Jobs\JobListing;
use App\Models\Messaging\Conversation;
use App\Models\Messaging\Message;
use App\Models\Moderation\Report;
use Database\Seeders\ModerationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class AdminTablesTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_candidate_thumbnail_is_private_and_never_resolves_a_different_role(): void
    {
        Storage::fake('local');
        $asset = AvatarAsset::factory()->create();
        $candidate = $this->seeker(['avatar_asset_id' => $asset->id]);
        $admin = $this->admin();
        $path = '/api/v1/admin/candidates/'.$candidate->id.'/avatar';
        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/admin/candidates')->assertOk()->assertJsonPath('data.0.avatar_url', $path)
            ->assertJsonMissingPath('data.0.avatar_path');
        $this->get($path)->assertOk()->assertHeader('Content-Type', $asset->mime);
        $this->get($path.'?w=64')->assertOk();
        $this->get('/api/v1/admin/candidates/'.$admin->id.'/avatar')->assertNotFound();
        Sanctum::actingAs($candidate);
        $this->getJson($path)->assertForbidden();
        Sanctum::actingAs($this->admin(AdminLevel::Analyst));
        $this->getJson($path)->assertForbidden();
    }

    public function test_moderation_full_lifecycle_is_attributed_and_cannot_grant_access_to_a_message(): void
    {
        $path = '/api/v1/admin/moderation';
        $moderator = $this->admin(AdminLevel::Moderator);
        $author = $this->seeker();
        $company = $this->employer()->company;
        $data = ['target_type' => 'company', 'target_id' => $company->id, 'reporter_id' => $author->id,
            'reason' => 'spam', 'details' => 'Check publication', 'status' => 'open', 'priority' => 'high', 'assignee_id' => $moderator->id];
        Sanctum::actingAs($author);
        $this->postJson($path, $data)->assertForbidden();
        Sanctum::actingAs($moderator);
        $this->postJson($path, [...$data, 'target_type' => 'message', 'target_id' => 99999])->assertForbidden();
        $this->postJson($path, [...$data, 'assignee_id' => $author->id])->assertUnprocessable();
        $this->postJson($path, [...$data, 'status' => 'resolved'])->assertUnprocessable();
        $id = $this->postJson($path, $data)->assertCreated()->assertJsonPath('data.priority', 'high')->json('data.id');
        $record = $path.'/'.$id;
        $this->putJson($record, [...$data, 'target_type' => 'message'])->assertForbidden();
        $this->putJson($record, [...$data, 'target_type' => 'candidate', 'target_id' => $author->id,
            'details' => 'New text', 'priority' => 'urgent', 'reason' => 'other', 'status' => 'resolved',
            'resolution_note' => 'Reviewed the records'])->assertOk();
        $this->getJson($record)->assertOk()->assertJsonPath('data.details', 'New text')
            ->assertJsonPath('data.priority', 'urgent')->assertJsonPath('data.resolved_by', $moderator->id)
            ->assertJsonPath('data.target_type', 'candidate')->assertJsonPath('data.reason', 'other');
        $this->getJson($path.'?status=open')->assertOk()->assertJsonPath('meta.total', 0)
            ->assertJsonPath('meta.status_counts.resolved', 1);
        Sanctum::actingAs($author);
        $this->deleteJson($record)->assertForbidden();
        Sanctum::actingAs($moderator);
        $this->deleteJson($record)->assertNoContent();
        $this->getJson($record)->assertNotFound();
        $this->assertDatabaseHas(AuditLog::class, ['action' => 'report.deleted', 'subject_id' => $id]);
    }

    public function test_seeded_moderation_uses_all_targets_and_preserves_edits(): void
    {
        $this->admin();
        $candidate = $this->seeker(['email' => 'hiring-candidate@jobboard.test']);
        $employer = $this->employer(['email' => 'hiring-employer@jobboard.test']);
        JobListing::factory()->for($employer->company)->create(['title' => 'Platform engineer']);
        $conversation = Conversation::factory()->create(['seeker_id' => $candidate->id, 'employer_id' => $employer->id]);
        Message::factory()->for($conversation)->create(['sender_id' => $employer->id]);
        $this->seed(ModerationSeeder::class);
        $first = Report::query()->firstOrFail();
        $first->update(['details' => 'Manual note']);
        $this->seed(ModerationSeeder::class);
        $this->assertSame('Manual note', $first->refresh()->details);
        $this->assertSame(7, Report::query()->has('assignment')->count());
        $this->assertSame(4, Report::query()->distinct()->count('reportable_type'));
        $this->assertSame(4, Report::query()->whereNotNull('resolved_at')->whereNotNull('resolution_note')->count());
    }

    public function test_content_filters_compose_before_pagination(): void
    {
        Sanctum::actingAs($this->admin());
        $path = '/api/v1/admin/content';
        $this->putJson($path.'/policy/en', ['title' => 'Alpha policy', 'body' => 'Filter this unique copy', 'published' => false])->assertOk();
        $this->putJson($path.'/other/en', ['title' => 'Alpha', 'body' => 'Filter irrelevant', 'published' => false])->assertOk();
        $row = $this->getJson($path.'?q=unique')->assertOk()->assertJsonPath('meta.total', 1)->json('data.0');
        $filters = ['q' => 'Alpha', 'title' => 'policy', 'slug' => 'olic', 'body' => 'unique', 'locale' => 'en', 'id' => $row['id'],
            'status' => 'draft', 'created_at' => substr($row['created_at'], 0, 10), 'updated_at' => substr($row['updated_at'], 0, 10)];
        $this->getJson($path.'?'.http_build_query($filters))->assertOk()->assertJsonPath('meta.total', 1);
        foreach (['status' => 'published', 'body' => 'irrelevant', 'title' => 'missing', 'id' => 99999, 'published_at' => '2000-01-01', 'created_at' => '2000-01-01'] as $key => $value) {
            $this->getJson($path.'?'.http_build_query([...$filters, $key => $value]))->assertOk()->assertJsonPath('meta.total', 0);
        }
        $this->getJson($path.'?status=wrong&updated_at=wrong')->assertUnprocessable();
        Sanctum::actingAs($this->seeker());
        $this->getJson($path)->assertForbidden();
    }
}
