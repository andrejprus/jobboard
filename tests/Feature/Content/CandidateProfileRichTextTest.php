<?php

namespace Tests\Feature\Content;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class CandidateProfileRichTextTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/candidate';

    public function test_profile_texts_keep_legacy_aliases_and_visibility(): void
    {
        $candidate = $this->seeker();
        $employer = $this->employer();
        Sanctum::actingAs($candidate);

        $summary = self::document('Backend', ' engineer');
        $achievements = self::document('Published research');
        $recommendations = self::document('Recommended by colleagues');
        $this->patchJson(self::API.'/profile', [
            'professional_summary' => 'Obsolete compatibility value',
            'professional_summary_document' => $summary,
            'achievements_document' => $achievements,
            'recommendations_document' => $recommendations,
        ])->assertOk()
            ->assertJsonPath('data.profile.about', 'Backend engineer')
            ->assertJsonPath('data.profile.professional_summary', 'Backend engineer')
            ->assertJsonPath('data.profile.about_document', $summary)
            ->assertJsonPath('data.profile.professional_summary_document', $summary)
            ->assertJsonPath('data.profile.achievements', 'Published research')
            ->assertJsonPath('data.profile.recommendations', 'Recommended by colleagues');

        $this->patchJson(self::API.'/profile', ['headline' => 'A new headline'])->assertOk()
            ->assertJsonPath('data.profile.about_document', $summary)
            ->assertJsonPath('data.profile.recommendations_document', $recommendations);
        $this->patchJson(self::API.'/profile', ['professional_summary_document' => ['type' => 'unsupported']])
            ->assertUnprocessable()->assertJsonValidationErrors(['professional_summary_document']);

        $this->patchJson(self::API.'/privacy', ['profile_audience' => 'public'])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/public/candidates/'.$candidate->id)->assertOk()
            ->assertJsonPath('data.profile.about_document', $summary)
            ->assertJsonPath('data.profile.achievements_document', $achievements)
            ->assertJsonPath('data.profile.recommendations_document', $recommendations);
        Sanctum::actingAs($employer);
        $this->getJson('/api/v1/employer/candidates/'.$candidate->id)->assertOk()
            ->assertJsonPath('data.profile.about_document', $summary);

        Sanctum::actingAs($candidate);
        $this->patchJson(self::API.'/profile', [
            'professional_summary' => 'Legacy text <strong>is literal</strong>',
            'achievements_document' => ['type' => 'doc', 'content' => [['type' => 'paragraph']]],
        ])->assertOk()->assertJsonPath('data.profile.about', 'Legacy text <strong>is literal</strong>')
            ->assertJsonPath('data.profile.about_document', null)
            ->assertJsonPath('data.profile.achievements', null)
            ->assertJsonPath('data.profile.achievements_document', null)
            ->assertJsonPath('data.profile.recommendations_document', $recommendations);

        $this->patchJson(self::API.'/privacy', ['profile_audience' => 'private'])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/public/candidates/'.$candidate->id)->assertNotFound();
        Sanctum::actingAs($employer);
        $this->getJson('/api/v1/employer/candidates/'.$candidate->id)->assertNotFound();
    }

    public function test_work_and_education_documents_stay_with_their_own_fields(): void
    {
        $candidate = $this->seeker();
        Sanctum::actingAs($candidate);
        $description = self::document('Maintained', ' public services');
        $duties = self::document('Operational handover');
        $achievements = self::document('Improved processing time');
        $education = self::document('Studies in distributed systems');
        $entryUrl = self::API.'/profile/entries';

        $id = $this->postJson($entryUrl, ['type' => 'work', 'data' => [
            'company_name' => 'Engineering firm',
            'job_title' => 'Developer',
            'start_date' => '2020-03-01',
            'description_document' => $description,
            'responsibilities_document' => $duties,
            'achievements_document' => $achievements,
        ]])->assertCreated()
            ->assertJsonPath('data.details.description', 'Maintained public services')
            ->assertJsonPath('data.details.responsibilities', 'Operational handover')
            ->assertJsonPath('data.details.duties_document', $duties)
            ->assertJsonPath('data.details.responsibilities_document', $duties)
            ->assertJsonPath('data.details.achievements', 'Improved processing time')
            ->assertJsonMissingPath('data.details.achievement_items')->json('data.id');

        $this->patchJson($entryUrl.'/'.$id, ['data' => ['job_title' => 'Senior developer']])->assertOk()
            ->assertJsonPath('data.details.description_document', $description)
            ->assertJsonPath('data.details.responsibilities_document', $duties)
            ->assertJsonPath('data.details.achievements_document', $achievements);
        $this->patchJson($entryUrl.'/'.$id, ['data' => ['responsibilities_document' => self::document(str_repeat('x', 5001))]])
            ->assertUnprocessable()->assertJsonValidationErrors(['responsibilities_document']);
        $this->postJson($entryUrl, ['type' => 'education', 'data' => [
            'institution' => 'University',
            'description_document' => $education,
        ]])->assertCreated()->assertJsonPath('data.details.description', 'Studies in distributed systems');

        $this->patchJson(self::API.'/privacy', ['profile_audience' => 'public'])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/public/candidates/'.$candidate->id)->assertOk()
            ->assertJsonPath('data.history.0.description_document', $description)
            ->assertJsonPath('data.history.0.duties_document', $duties)
            ->assertJsonPath('data.history.0.achievements_document', $achievements)
            ->assertJsonPath('data.history.1.description_document', $education);

        Sanctum::actingAs($candidate);
        $this->patchJson($entryUrl.'/'.$id, ['data' => ['responsibilities' => 'Legacy duties']])->assertOk()
            ->assertJsonPath('data.details.responsibilities_document', null)
            ->assertJsonPath('data.details.description_document', $description);
        $this->patchJson(self::API.'/privacy', ['show_work_history' => false])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/public/candidates/'.$candidate->id)->assertOk()
            ->assertJsonPath('data.history.0.type', 'education')->assertJsonCount(1, 'data.history');
    }

    public function test_work_achievements_can_be_saved_as_a_list_and_use_the_existing_rich_text_projection(): void
    {
        $candidate = $this->seeker();
        Sanctum::actingAs($candidate);
        $url = self::API.'/profile/entries';
        $role = ['company_name' => 'North Studio', 'job_title' => 'Developer', 'start_date' => '2024-01-02'];
        $items = ['Reduced review time.', 'Documented the release process.'];
        $created = $this->postJson($url, ['type' => 'work', 'data' => $role + ['achievements' => $items]])
            ->assertCreated()->assertJsonPath('data.details.achievement_items', $items)
            ->assertJsonPath('data.details.achievements', implode("\n", $items))
            ->assertJsonPath('data.details.achievements_document.content.0.type', 'bulletList');
        $entryUrl = $url.'/'.$created->json('data.id');

        $this->patchJson($entryUrl, ['data' => ['end_date' => '2024-02-02']])
            ->assertOk()->assertJsonPath('data.details.achievement_items', $items);
        foreach ([
            [['name' => 'Not a list'], 'achievement_items'],
            [[str_repeat('x', 501)], 'achievement_items.0'],
            [["Two\nlines"], 'achievement_items.0'],
            [array_fill(0, 11, str_repeat('x', 500)), 'achievement_items'],
        ] as [$invalid, $field]) {
            $this->patchJson($entryUrl, ['data' => ['achievement_items' => $invalid]])
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }

        $this->patchJson(self::API.'/privacy', ['profile_audience' => 'public'])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/public/candidates/'.$candidate->id)->assertOk()
            ->assertJsonPath('data.history.0.achievements_document.content.0.content.1.content.0.content.0.text', $items[1]);

        Sanctum::actingAs($candidate);
        $many = array_map(fn (int $i) => "Result {$i}", range(1, 51));
        $this->patchJson($entryUrl, ['data' => ['achievement_items' => $many]])->assertOk()
            ->assertJsonPath('data.details.achievement_items', $many);
        $this->patchJson($entryUrl, ['data' => ['achievement_items' => []]])->assertOk()
            ->assertJsonPath('data.details.achievements', null)->assertJsonPath('data.details.achievements_document', null);
    }

    public function test_portfolio_multipart_keeps_rich_description_and_private_media_permissions(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $owner = $this->seeker();
        $employer = $this->employer();
        Sanctum::actingAs($owner);

        $description = self::document('Designed', ' a workbench');
        $entry = $this->post(self::API.'/profile/entries', [
            'type' => 'portfolio',
            'data_json' => json_encode(['title' => 'Workbench', 'visibility' => 'employers', 'description_document' => $description], JSON_THROW_ON_ERROR),
            'data' => ['attachments' => [UploadedFile::fake()->create('review.pdf', 12, 'application/pdf')]],
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.details.description', 'Designed a workbench')
            ->assertJsonPath('data.details.description_document', $description)
            ->assertJsonMissingPath('data.details.attachment_files')->json('data');
        $this->get($entry['assets'][0]['url'])->assertDownload('review.pdf');
        Storage::disk('public')->assertDirectoryEmpty('/');

        $this->patchJson(self::API.'/privacy', ['profile_audience' => 'public'])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/public/candidates/'.$owner->id)->assertOk()->assertJsonCount(0, 'data.portfolio');
        Sanctum::actingAs($employer);
        $this->getJson('/api/v1/employer/candidates/'.$owner->id)->assertOk()
            ->assertJsonPath('data.portfolio.0.details.description_document', $description);
        $this->get($entry['assets'][0]['url'])->assertForbidden();
    }

    private static function document(string $bold, string $next = ''): array
    {
        $content = [['type' => 'text', 'text' => $bold, 'marks' => [['type' => 'bold']]]];
        if ($next !== '') {
            $content[] = ['type' => 'text', 'text' => $next];
        }

        return ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => $content]]];
    }
}
