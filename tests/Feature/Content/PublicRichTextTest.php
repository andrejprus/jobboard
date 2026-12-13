<?php

namespace Tests\Feature\Content;

use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use App\Models\ContentManagement\EditorialPublication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class PublicRichTextTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_content_projects_the_document_to_plain_text_for_legacy_clients(): void
    {
        Sanctum::actingAs($this->admin());
        $document = $this->boldDocument('<conditions>');
        array_unshift($document['content'][0]['content'], ['type' => 'text', 'text' => 'Terms & ']);
        $route = '/api/v1/admin/content/terms/en';

        $this->putJson($route, ['title' => 'Terms', 'body_document' => $document, 'published' => false])
            ->assertOk()->assertJsonPath('data.body', 'Terms & <conditions>')->assertJsonPath('data.body_document', $document);
        $this->getJson('/api/v1/public/content/terms')->assertNotFound();

        $this->putJson($route, ['title' => 'Terms', 'body_document' => $document, 'published' => true])->assertOk();
        $this->getJson('/api/v1/admin/content')->assertOk()->assertJsonPath('data.0.body_document', $document);
        $this->getJson('/api/v1/public/content/terms')->assertOk()
            ->assertJsonPath('data.body', 'Terms & <conditions>')->assertJsonPath('data.body_document', $document);

        $this->putJson($route, ['title' => 'Terms', 'body' => 'Legacy terms', 'published' => true])
            ->assertOk()->assertJsonPath('data.body_document', null);
        $this->getJson('/api/v1/public/content/terms')->assertOk()
            ->assertJsonPath('data.body', 'Legacy terms')->assertJsonPath('data.body_document', null);
    }

    public function test_faq_drafts_require_a_named_category_and_an_answer_for_each_grouped_question(): void
    {
        $this->withoutVite();
        Sanctum::actingAs($this->admin());
        $document = ['type' => 'doc', 'content' => [
            ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [['type' => 'text', 'text' => 'Access']]],
            ['type' => 'heading', 'attrs' => ['level' => 3], 'content' => [['type' => 'text', 'text' => 'Where?']]],
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Here & there.']]],
        ]];
        $route = '/api/v1/admin/content/faq/en';
        foreach (array_keys($document['content']) as $field) {
            $invalid = $document;
            unset($invalid['content'][$field]['content']);
            $this->putJson($route.'/draft', ['title' => 'FAQ', 'body_document' => $invalid, 'expected_revision' => 0])
                ->assertUnprocessable()->assertJsonValidationErrors('body_document');
        }
        $this->putJson($route, ['title' => 'FAQ', 'body_document' => $document, 'published' => true])->assertOk();
        $this->getJson('/api/v1/public/content/faq?locale=en')->assertOk()->assertJsonPath('data.body_document', $document);
        $this->get('/faq?lang=en')->assertOk()->assertSeeInOrder(['Access', 'Where?', 'Here & there.']);
        $this->get('/faq?lang=lt')->assertOk()->assertDontSee('Here & there.');
    }

    public function test_platform_content_rejects_empty_oversized_and_unsupported_documents(): void
    {
        Sanctum::actingAs($this->admin());
        $route = '/api/v1/admin/content/terms/en';

        foreach ([
            ['type' => 'doc', 'content' => [['type' => 'paragraph']]],
            ['type' => 'doc', 'content' => [['type' => 'image']]],
            $this->boldDocument(str_repeat('x', 20001)),
        ] as $invalid) {
            $this->putJson($route, ['title' => 'Terms', 'body_document' => $invalid, 'published' => true])
                ->assertUnprocessable()->assertJsonValidationErrors('body_document');
        }

        $this->assertDatabaseMissing(EditorialPublication::class, ['slug' => 'terms', 'locale' => 'en']);
    }

    public function test_workspace_company_narrative_documents_are_public_and_legacy_updates_clear_only_matching_formatting(): void
    {
        $owner = $this->employer();
        Sanctum::actingAs($owner);
        $description = $this->boldDocument('About the team');
        $history = $this->boldDocument('Started in Vilnius');
        $mission = $this->boldDocument('Build for everyone');
        $workspace = '/api/v1/employer/company';
        $public = '/api/v1/public/companies/'.$owner->company->slug;

        $this->patchJson($workspace, [
            'description_document' => $description,
            'history_document' => $history,
            'mission_document' => $mission,
            'legal_address' => 'Private address',
        ])->assertOk()->assertJsonPath('data.description', 'About the team')
            ->assertJsonPath('data.description_document', $description)
            ->assertJsonPath('data.profile.history', 'Started in Vilnius');

        $this->getJson($public)->assertOk()
            ->assertJsonPath('data.description_document', $description)
            ->assertJsonPath('data.profile.history_document', $history)
            ->assertJsonPath('data.profile.mission_document', $mission)
            ->assertJsonMissingPath('data.profile.legal_address');

        $this->patchJson($workspace, ['history' => 'New timeline'])->assertOk()
            ->assertJsonPath('data.profile.history_document', null)
            ->assertJsonPath('data.profile.mission_document', $mission);
        $this->putJson('/api/companies/'.$owner->company->id, ['description' => 'Plain legacy description'])
            ->assertOk()->assertJsonPath('description', 'Plain legacy description');
        $this->getJson($public)->assertOk()
            ->assertJsonPath('data.description', 'Plain legacy description')
            ->assertJsonMissingPath('data.description_document')
            ->assertJsonPath('data.profile.history', 'New timeline')
            ->assertJsonMissingPath('data.profile.history_document')
            ->assertJsonPath('data.profile.mission_document', $mission);
        $this->assertDatabaseHas(CompanyProfile::class, ['company_id' => $owner->company->id, 'description_document' => null]);
    }

    public function test_company_creation_saves_the_document_and_rejects_invalid_structure_before_writing(): void
    {
        $owner = $this->employerWithoutCompany();
        Sanctum::actingAs($owner);
        $route = '/api/companies';
        $invalid = ['type' => 'doc', 'content' => [['type' => 'image']]];
        $this->postJson($route, ['name' => 'Invalid company', 'description_document' => $invalid])
            ->assertUnprocessable()->assertJsonValidationErrors('description_document');
        $this->assertDatabaseMissing(Company::class, ['user_id' => $owner->id]);

        $document = $this->boldDocument('A new company ');
        $slug = $this->postJson($route, ['name' => 'JobBoard Studio', 'description_document' => $document])
            ->assertCreated()->assertJsonPath('description', 'A new company')->json('slug');
        $this->getJson('/api/v1/public/companies/'.$slug)->assertOk()
            ->assertJsonPath('data.description_document', $document);
    }

    public function test_invalid_company_narrative_does_not_change_base_or_profile_fields(): void
    {
        $owner = $this->employer();
        Sanctum::actingAs($owner);
        $invalid = $this->boldDocument('Link label');
        $invalid['content'][0]['content'][0]['marks'] = [['type' => 'link', 'attrs' => ['href' => '/relative']]];

        $this->patchJson('/api/v1/employer/company', [
            'name' => 'This name must not persist',
            'mission_document' => $invalid,
        ])->assertUnprocessable()->assertJsonValidationErrors('mission_document');

        $this->assertSame($owner->company->name, $owner->company->fresh()->name);
        $this->assertFalse(CompanyProfile::query()->where('company_id', $owner->company->id)->exists());
    }

    private function boldDocument(string $text): array
    {
        return [
            'type' => 'doc',
            'content' => [['type' => 'paragraph', 'content' => [
                ['type' => 'text', 'text' => $text, 'marks' => [['type' => 'bold']]],
            ]]],
        ];
    }
}
