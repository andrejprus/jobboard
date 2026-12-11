<?php

namespace Tests\Feature\Content;

use App\Models\Applications\Application;
use App\Models\Jobs\JobListing;
use App\Models\TalentPools\RecruitmentTalentEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class RecruitmentContentRichTextTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/employer';

    public function test_interview_instructions_are_preserved_on_rescheduling_and_visible_to_the_invited_candidate(): void
    {
        $employer = $this->employer();
        $candidate = $this->seeker();
        $application = Application::factory()->for(JobListing::factory()->for($employer->company), 'job')->for($candidate)->create();
        $document = $this->document('a recent project');

        Sanctum::actingAs($employer);
        $schedule = [
            'format' => 'remote',
            'starts_at' => now()->addDays(2)->toIso8601String(),
            'ends_at' => now()->addDays(2)->addHour()->toIso8601String(),
        ];
        $id = $this->postJson(self::API.'/interviews', [
            ...$schedule, 'application_id' => $application->id, 'instructions_document' => $document,
        ])->assertCreated()
            ->assertJsonPath('data.instructions', 'Discuss a recent project')
            ->assertJsonPath('data.instructions_document', $document)->json('data.id');

        Sanctum::actingAs($this->seeker());
        $this->getJson('/api/v1/candidate/interviews')->assertOk()->assertJsonCount(0, 'data');
        Sanctum::actingAs($candidate);
        $this->getJson('/api/v1/candidate/interviews')->assertOk()
            ->assertJsonPath('data.0.instructions_document', $document);

        Sanctum::actingAs($employer);
        $url = self::API.'/interviews/'.$id;
        $schedule['starts_at'] = now()->addDays(3)->toIso8601String();
        $schedule['ends_at'] = now()->addDays(3)->addHour()->toIso8601String();
        $this->patchJson($url, $schedule)->assertOk()->assertJsonPath('data.instructions_document', $document);
        $this->patchJson($url, [...$schedule, 'instructions' => 'Plain instructions'])->assertOk()
            ->assertJsonPath('data.instructions', 'Plain instructions')
            ->assertJsonMissingPath('data.instructions_document');
    }

    public function test_task_status_changes_keep_the_document_and_company_scope(): void
    {
        $owner = $this->employer();
        $document = $this->document('the remaining issue');
        Sanctum::actingAs($owner);

        $this->postJson(self::API.'/tasks', [
            'title' => 'Invalid task',
            'description_document' => $this->document(str_repeat('x', 4001)),
        ])->assertUnprocessable()->assertJsonValidationErrors('description_document');
        $id = $this->postJson(self::API.'/tasks', [
            'title' => 'Follow up', 'description_document' => $document,
        ])->assertCreated()->assertJsonPath('data.description_document', $document)
            ->assertJsonPath('data.description', 'Discuss the remaining issue')->json('data.id');

        $url = self::API.'/tasks/'.$id;
        $this->patchJson($url, ['status' => 'done'])->assertOk()
            ->assertJsonPath('data.status', 'done')->assertJsonPath('data.description_document', $document);
        $this->getJson(self::API.'/tasks')->assertOk()->assertJsonPath('data.0.description_document', $document);

        Sanctum::actingAs($this->employer());
        $this->getJson(self::API.'/tasks')->assertOk()->assertJsonCount(0, 'data');
        $this->patchJson($url, ['status' => 'open'])->assertNotFound();

        Sanctum::actingAs($owner);
        $this->patchJson($url, ['description' => 'Plain replacement'])->assertOk()
            ->assertJsonPath('data.description', 'Plain replacement')
            ->assertJsonMissingPath('data.description_document');
    }

    public function test_talent_pool_note_retries_are_idempotent_and_respect_visibility_and_retention(): void
    {
        $owner = $this->employer();
        $candidate = $this->seeker();
        $application = Application::factory()->for(JobListing::factory()->for($owner->company), 'job')->for($candidate)->create();
        $document = $this->document('the next opening');
        Sanctum::actingAs($owner);

        $list = $this->postJson(self::API.'/talent-pool', ['name' => 'Future applicants'])->assertCreated()->json('data.id');
        $listUrl = self::API.'/talent-pool/'.$list;
        $entryUrl = $listUrl.'/applications/'.$application->id;
        $retention = ['retain_until' => now()->addDays(2)->toDateString(), 'tags' => ['Engineering']];
        $entry = [...$retention, 'note_document' => $document];
        $entryId = $this->putJson($entryUrl, $entry)->assertOk()
            ->assertJsonPath('data.note', 'Discuss the next opening')->assertJsonPath('data.note_document', $document)->json('data.id');
        $stored = RecruitmentTalentEntry::query()->where('id', $entryId);
        $updatedAt = $stored->firstOrFail(['updated_at'])->getRawOriginal('updated_at');
        $this->travel(2)->seconds();
        $this->putJson($entryUrl, $entry)->assertOk()->assertJsonPath('data.id', $entryId);
        $this->assertSame($updatedAt, $stored->firstOrFail(['updated_at'])->getRawOriginal('updated_at'));

        $retention['retain_until'] = now()->addDays(3)->toDateString();
        $this->putJson($entryUrl, $retention)->assertOk()->assertJsonPath('data.note_document', $document);
        $this->getJson($listUrl)->assertOk()->assertJsonPath('data.0.note_document', $document);

        Sanctum::actingAs($this->employer());
        $this->getJson($listUrl)->assertNotFound();
        $this->putJson($entryUrl, $entry)->assertNotFound();

        Sanctum::actingAs($owner);
        $candidate->settings()->create(['data' => ['hidden_company_ids' => [$owner->company->id]]]);
        $this->getJson($listUrl)->assertOk()->assertJsonCount(0, 'data');
        $candidate->settings()->delete();
        $this->putJson($entryUrl, [...$retention, 'note' => 'Plain note'])->assertOk()
            ->assertJsonPath('data.note', 'Plain note')->assertJsonMissingPath('data.note_document');
        $this->travel(4)->days();
        $this->getJson($listUrl)->assertOk()->assertJsonCount(0, 'data');
    }

    private function document(string $boldText): array
    {
        return [
            'type' => 'doc',
            'content' => [['type' => 'paragraph', 'content' => [
                ['type' => 'text', 'text' => 'Discuss '],
                ['type' => 'text', 'text' => $boldText, 'marks' => [['type' => 'bold']]],
            ]]],
        ];
    }
}
