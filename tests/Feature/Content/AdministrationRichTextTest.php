<?php

namespace Tests\Feature\Content;

use App\Models\JobCategories\Category;
use App\Models\Jobs\JobListing;
use App\Models\Notifications\CabinetNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class AdministrationRichTextTest extends TestCase
{
    use RefreshDatabase;

    public function test_reference_description_keeps_its_document_and_the_public_catalog_contract(): void
    {
        $category = Category::factory()->create(['name' => 'Engineering']);
        Sanctum::actingAs($this->admin());
        $path = '/api/v1/admin/references/categories/'.$category->id;
        $document = $this->document('Engineering teams');

        $this->patchJson($path, ['description_document' => $document])->assertOk()
            ->assertJsonPath('data.description', 'For Engineering teams')->assertJsonPath('data.description_document', $document);
        $this->getJson('/api/v1/admin/references/categories')->assertOk()->assertJsonPath('data.0.description_document', $document);
        $this->getJson('/api/v1/public/references/categories')->assertOk()->assertJsonMissingPath('data.0.description_document');
        $this->patchJson($path, ['sort_order' => 3])->assertOk()->assertJsonPath('data.description_document', $document);
        $this->patchJson($path, ['description' => 'Legacy replacement'])->assertOk()->assertJsonMissingPath('data.description_document');
        $this->patchJson($path, ['description_document' => ['type' => 'image']])->assertUnprocessable()
            ->assertJsonValidationErrors('description_document');
    }

    public function test_manual_notification_is_private_and_format_is_part_of_retry_identity(): void
    {
        $candidate = $this->seeker();
        $other = $this->seeker();
        Sanctum::actingAs($this->admin());
        $url = '/api/v1/admin/users/'.$candidate->id;
        $headers = ['Idempotency-Key' => 'e0898844-42c6-40da-a866-973085d34546'];
        $document = $this->document('your account');
        $notice = ['action' => 'notify', 'title' => 'Notice', 'message_document' => $document];

        $this->patchJson($url, $notice, $headers)->assertOk();
        $this->patchJson($url, $notice, $headers)->assertOk();
        $this->patchJson($url, [...$notice, 'message_document' => $this->document('your account', 'italic')], $headers)->assertConflict();
        $bad = $this->document('Link');
        $bad['content'][0]['content'][1]['marks'] = [['type' => 'link', 'attrs' => ['href' => 'javascript:open()']]];
        $this->patchJson($url, [...$notice, 'message_document' => $bad])->assertUnprocessable()->assertJsonValidationErrors('message_document');
        $this->patchJson($url, [...$notice, 'message_document' => ['type' => 'doc']])->assertUnprocessable()->assertJsonValidationErrors('message_document');
        $this->assertDatabaseCount(CabinetNotification::class, 1);

        Sanctum::actingAs($candidate);
        $this->getJson('/api/v1/candidate/notifications')->assertOk()->assertJsonPath('data.0.message', 'For your account')
            ->assertJsonPath('data.0.message_document', $document);
        Sanctum::actingAs($other);
        $this->getJson('/api/v1/candidate/notifications')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_employer_reads_their_own_admin_message_from_the_existing_feed(): void
    {
        $employer = $this->employer();
        $other = $this->employer();
        Sanctum::actingAs($this->admin());
        $document = $this->document('the recruiting team');
        $this->patchJson('/api/v1/admin/users/'.$employer->id, [
            'action' => 'notify', 'title' => 'Notice', 'message_document' => $document,
        ])->assertOk();
        $id = 'notice-'.CabinetNotification::query()->where('user_id', $employer->id)->first(['id'])?->getRawOriginal('id');

        Sanctum::actingAs($other);
        $this->getJson('/api/v1/employer/notifications')->assertOk()->assertJsonMissing(['id' => $id]);
        $this->patchJson('/api/v1/employer/notifications/'.$id.'/read')->assertNotFound();

        Sanctum::actingAs($employer);
        $this->getJson('/api/v1/employer/notifications')->assertOk()->assertJsonPath('data.0.id', $id)
            ->assertJsonPath('data.0.message_document', $document)->assertJsonPath('meta.unread', 1);
        $this->patchJson('/api/v1/employer/notifications/'.$id.'/read')->assertOk();
        $this->getJson('/api/v1/employer/notifications')->assertOk()->assertJsonPath('meta.unread', 0);
    }

    public function test_public_job_details_reuse_the_company_document_without_expanding_list_items(): void
    {
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        Sanctum::actingAs($owner);
        $document = $this->document('the public');
        $this->patchJson('/api/v1/employer/company', ['description_document' => $document, 'legal_address' => 'Private address'])->assertOk();

        $this->getJson('/api/v1/public/jobs/'.$job->slug)->assertOk()
            ->assertJsonPath('data.company.description_document', $document)->assertJsonMissingPath('data.company.legal_address');
        $this->getJson('/api/v1/public/jobs')->assertOk()->assertJsonMissingPath('data.0.company.description_document');

        $this->patchJson('/api/v1/employer/company', ['description' => 'Legacy text'])->assertOk();
        $this->getJson('/api/v1/public/jobs/'.$job->slug)->assertOk()
            ->assertJsonPath('data.company.description', 'Legacy text')->assertJsonMissingPath('data.company.description_document');
    }

    private function document(string $value, string $mark = 'bold'): array
    {
        return ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'For '],
            ['type' => 'text', 'text' => $value, 'marks' => [['type' => $mark]]],
        ]]]];
    }
}
