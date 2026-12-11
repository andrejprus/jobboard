<?php

namespace Tests\Feature\Content;

use App\Models\Applications\Application;
use App\Models\JobOffers\RecruitmentOffer;
use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class OfferRichTextTest extends TestCase
{
    use RefreshDatabase;

    public function test_formatted_terms_keep_compatible_text_and_freeze_with_the_sent_version(): void
    {
        $owner = $this->employer();
        $candidate = $this->seeker();
        $job = JobListing::factory()->for($owner->company)->create(['status' => 'active']);
        $application = Application::factory()->for($job, 'job')->for($candidate)->create();
        $employerUrl = "/api/v1/employer/applications/{$application->id}/offers";
        $candidateUrl = "/api/v1/candidate/applications/{$application->id}/offers";
        $fields = ['title' => 'Engineer', 'expires_on' => now()->addWeek()->toDateString()];
        $document = $this->document([
            ['type' => 'text', 'text' => 'Employment on a '],
            ['type' => 'text', 'text' => 'full-time', 'marks' => [['type' => 'bold']]],
            ['type' => 'text', 'text' => ' basis.'],
        ]);
        $plain = 'Employment on a full-time basis.';

        Sanctum::actingAs($owner);
        $offerId = $this->postJson($employerUrl, [...$fields, 'terms_document' => $document])
            ->assertCreated()->assertJsonPath('data.terms', $plain)
            ->assertJsonPath('data.terms_document', $document)->json('data.id');
        $this->patchJson("$employerUrl/$offerId", [...$fields, 'terms' => $plain, 'revision' => 1])
            ->assertOk()->assertJsonPath('data.revision', 2)
            ->assertJsonPath('data.terms_document', $document);

        $revisedDocument = $this->document([
            ['type' => 'text', 'text' => 'Flexible schedule', 'marks' => [['type' => 'italic']]],
        ]);
        $this->patchJson("$employerUrl/$offerId", [
            ...$fields, 'terms' => 'Mismatched legacy text', 'terms_document' => $revisedDocument, 'revision' => 2,
        ])->assertOk()->assertJsonPath('data.revision', 3)
            ->assertJsonPath('data.terms', 'Flexible schedule')
            ->assertJsonPath('data.terms_document', $revisedDocument);

        Sanctum::actingAs($candidate);
        $this->getJson($candidateUrl)->assertOk()->assertJsonPath('data', []);

        Sanctum::actingAs($owner);
        $revision = 3;
        foreach (['submit', 'approve', 'send'] as $action) {
            $revision = $this->postJson("$employerUrl/$offerId/actions", ['action' => $action, 'revision' => $revision])
                ->assertOk()->json('data.revision');
        }
        $this->patchJson("$employerUrl/$offerId", [
            ...$fields, 'terms_document' => $document, 'revision' => $revision,
        ])->assertConflict();

        Sanctum::actingAs($candidate);
        $this->getJson($candidateUrl)->assertOk()->assertJsonPath('data.0.terms', 'Flexible schedule')
            ->assertJsonPath('data.0.terms_document', $revisedDocument)->assertJsonMissingPath('data.0.revision');
    }

    public function test_unsupported_empty_and_overlong_documents_are_rejected(): void
    {
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        $application = Application::factory()->for($job, 'job')->create();
        $url = "/api/v1/employer/applications/{$application->id}/offers";
        $fields = ['title' => 'Engineer', 'expires_on' => now()->addWeek()->toDateString()];

        Sanctum::actingAs($owner);
        foreach ([
            ['type' => 'doc', 'content' => [['type' => 'unknown']]],
            $this->document([['type' => 'text', 'text' => 'Agreement', 'marks' => [
                ['type' => 'link', 'attrs' => ['href' => 'ftp://example.com/agreement']],
            ]]]),
            $this->document([]),
            $this->document([['type' => 'text', 'text' => "\u{00a0}"]]),
            $this->document([['type' => 'text', 'text' => str_repeat('a', 20001)]]),
        ] as $invalidDocument) {
            $this->postJson($url, [...$fields, 'terms' => 'Legacy fallback', 'terms_document' => $invalidDocument])
                ->assertUnprocessable()->assertJsonValidationErrors('terms_document');
        }
        $this->assertDatabaseCount(RecruitmentOffer::class, 0);
    }

    public function test_legacy_strings_remain_literal_and_a_changed_string_replaces_formatted_terms(): void
    {
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        $application = Application::factory()->for($job, 'job')->create();
        $url = "/api/v1/employer/applications/{$application->id}/offers";
        $fields = ['title' => 'Engineer', 'expires_on' => now()->addWeek()->toDateString()];
        $legacy = "Schedule: <strong>flexible</strong>\nStart date by agreement.";

        Sanctum::actingAs($owner);
        $id = $this->postJson($url, [...$fields, 'terms' => $legacy])
            ->assertCreated()->assertJsonPath('data.terms', $legacy)
            ->assertJsonPath('data.terms_document', null)->json('data.id');
        $document = $this->document([['type' => 'text', 'text' => 'Full-time']]);
        $this->patchJson("$url/$id", [...$fields, 'terms_document' => $document, 'revision' => 1])
            ->assertOk()->assertJsonPath('data.terms_document', $document);
        $this->patchJson("$url/$id", [...$fields, 'terms' => $legacy, 'revision' => 2])
            ->assertOk()->assertJsonPath('data.terms', $legacy)->assertJsonPath('data.terms_document', null);
    }

    private function document(array $inline): array
    {
        return ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => $inline]]];
    }
}
