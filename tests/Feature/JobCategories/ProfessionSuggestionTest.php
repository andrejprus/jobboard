<?php

namespace Tests\Feature\JobCategories;

use App\Actions\JobCategories\ImportLpkCatalog;
use App\Enums\Companies\CompanyStatus;
use App\Enums\CompanyTeams\TeamMemberRole;
use App\Enums\Identity\AdminLevel;
use App\Enums\JobCategories\OccupationAliasKind;
use App\Enums\JobCategories\ProfessionSuggestionStatus;
use App\Http\Resources\JobCategories\ProfessionSuggestionResource;
use App\Models\Audit\AuditLog;
use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\JobCategories\ProfessionSuggestion;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobCategories\ReferenceSourceRecord;
use App\Queries\JobCategories\ProfessionSuggestions;
use App\Services\JobCategories\LpkDataset;
use App\Services\JobCategories\OccupationIndex;
use Database\Factories\JobCategories\CatalogOccupation;
use Database\Seeders\ProfessionSynonymsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class ProfessionSuggestionTest extends TestCase
{
    use RefreshDatabase;

    private const EMPLOYER = '/api/v1/employer/profession-suggestions';

    private const ADMIN = '/api/v1/admin/profession-suggestions';

    private array $input;

    private int $developer;

    protected function setUp(): void
    {
        parent::setUp();
        app(ImportLpkCatalog::class)->run(LpkDataset::read(['lt', 'en', 'ru']));
        $ids = CatalogOccupation::find('251203')->ids;
        $this->developer = $ids['profession_id'];
        $this->input = [
            'profession_name' => 'Sensor simulation designer',
            'category_id' => $ids['category_id'], 'subcategory_id' => $ids['subcategory_id'],
            'description' => 'Develops simulation software for optical sensors.',
            'alternative_names' => ['Optical sensor simulation specialist'],
            'suggested_skills' => ['Ray tracing', 'C++'],
            'locale' => 'en', 'justification' => 'Our simulation team needs this role.',
        ];
    }

    public function test_employer_submission_is_private_repeatable_and_checked_for_catalog_synonyms(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        $url = self::EMPLOYER.'?company_id='.$owner->company->id;
        $input = ['alternative_names' => ['  Programuotojas  ']] + $this->input;
        $count = ReferenceEntry::query()->count();
        $this->postJson($url, $input)->assertUnauthorized();
        Sanctum::actingAs($this->seeker());
        $this->postJson($url, $input)->assertForbidden();
        Sanctum::actingAs($other);
        $this->postJson($url, $input)->assertForbidden();
        $viewer = $this->employerWithoutCompany();
        CompanyMember::factory()->create(['user_id' => $viewer->id, 'company_id' => $owner->company->id, 'role' => TeamMemberRole::Viewer]);
        Sanctum::actingAs($viewer);
        $this->postJson($url, $input)->assertForbidden();
        Sanctum::actingAs($owner);
        $id = $this->postJson($url, $input, ['Accept-Language' => 'en'])->assertCreated()
            ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.company_id', $owner->company->id)
            ->assertJsonPath('data.profession_id', null)->assertJsonPath('data.suggested_skills', ['Ray tracing', 'C++'])
            ->assertJsonPath('data.alternative_names', ['Programuotojas'])
            ->assertJsonPath('data.category_label', 'IT, programming and data')
            ->assertJsonPath('data.subcategory_label', 'Software developers')
            ->assertJsonMissingPath('data.author_id')->assertJsonMissingPath('data.submission_hash')
            ->assertJsonMissingPath('data.review_hash')->assertJsonMissingPath('data.reviewer_id')
            ->assertJsonMissingPath('data.possible_duplicate_ids')->json('data.id');
        $repeat = $this->postJson($url, $input, ['Accept-Language' => 'lt'])->assertOk()
            ->assertJsonPath('data.id', $id)->assertJsonPath('data.possible_duplicates.0.name', 'Programinės įrangos kūrėjas');
        $this->assertContains($this->developer, $repeat->json('data.possible_duplicates.*.id'));
        $this->assertSame(1, ProfessionSuggestion::query()->count());
        $this->assertSame($count, ReferenceEntry::query()->count());
        $this->getJson(self::ADMIN)->assertForbidden();
        $this->patchJson(self::ADMIN.'/'.$id, ['status' => 'approved'])->assertForbidden();
        Sanctum::actingAs($other);
        $second = $this->postJson(self::EMPLOYER, $input)->assertCreated()->assertJsonPath('data.company_id', $other->company->id);
        $this->assertNotSame($id, $second->json('data.id'));
        $this->assertSame(2, ProfessionSuggestion::query()->count());
        $this->assertSame(2, AuditLog::query()->where('action', 'profession_suggestion.submitted')->count());
        $this->assertFalse(AuditLog::query()->where('action', 'profession_suggestion.submitted')->whereNotNull('meta')->exists());
        $this->assertSame($count, ReferenceEntry::query()->count());
    }

    public function test_replay_honors_the_selected_company_and_current_membership_and_company_status(): void
    {
        $member = $this->employerWithoutCompany();
        $first = $this->employer()->company;
        $other = $this->employer()->company;
        $membership = CompanyMember::factory()->create(['user_id' => $member->id, 'company_id' => $first->id, 'role' => TeamMemberRole::HrManager]);
        CompanyMember::factory()->create(['user_id' => $member->id, 'company_id' => $other->id, 'role' => TeamMemberRole::HrManager]);
        Sanctum::actingAs($member);
        $url = self::EMPLOYER.'?company_id='.$first->id;
        $otherUrl = self::EMPLOYER.'?company_id='.$other->id;
        $id = $this->postJson($url, $this->input)->assertCreated()->assertJsonPath('data.company_id', $first->id)->json('data.id');
        $this->postJson($url, array_reverse($this->input))->assertOk()->assertJsonPath('data.id', $id);
        $otherId = $this->postJson($otherUrl, $this->input)->assertCreated()->assertJsonPath('data.company_id', $other->id)->json('data.id');
        $this->assertNotSame($id, $otherId);
        $membership->update(['active' => false]);
        $this->postJson($url, $this->input)->assertForbidden();
        $this->postJson($otherUrl, $this->input)->assertOk()->assertJsonPath('data.id', $otherId);
        $other->forceFill(['company_status' => CompanyStatus::Suspended])->save();
        $this->postJson($otherUrl, $this->input)->assertForbidden();
        $this->assertSame(2, ProfessionSuggestion::query()->count());
    }

    public function test_nested_validation_names_follow_the_interface_language(): void
    {
        Sanctum::actingAs($this->employer());
        $invalid = ['alternative_names' => ['Test', 'TEST'], 'suggested_skills' => ['Optics', 'oPTiCs']] + $this->input;
        foreach (['en' => ['Alternative names', 'Suggested skills'], 'lt' => ['Kiti pavadinimai', 'Siūlomi įgūdžiai']] as $locale => [$names, $skills]) {
            $errors = $this->postJson(self::EMPLOYER, $invalid, ['Accept-Language' => $locale])->assertUnprocessable()
                ->assertJsonValidationErrors(['alternative_names.0', 'suggested_skills.1'])->json('errors');
            $this->assertStringContainsString($names, $errors['alternative_names.0'][0]);
            $this->assertStringContainsString($skills, $errors['suggested_skills.1'][0]);
        }
        $this->assertSame(0, ProfessionSuggestion::query()->count());
    }

    public function test_rollback_and_reinstall_preserve_the_company_and_existing_catalog(): void
    {
        $before = ProfessionSuggestion::factory()->create();
        $migration = require database_path('migrations/2026_12_28_000014_create_profession_suggestions.php');
        $migration->down();
        $this->assertTrue(Company::query()->whereKey($before->company_id)->exists());
        $this->assertSame('251203', ReferenceEntry::query()->findOrFail($this->developer)->code);
        $migration->up();
        $this->assertSame(0, ProfessionSuggestion::query()->count());
        $after = ProfessionSuggestion::factory()->create(['company_id' => $before->company_id]);
        $this->assertSame($before->subcategory_id, $after->subcategory_id);
    }

    public function test_employer_can_submit_all_distinct_alternative_names(): void
    {
        Sanctum::actingAs($this->employer());
        $names = array_map(fn (int $number) => 'Optical engineer '.$number, range(1, 11));
        $this->postJson(self::EMPLOYER, ['alternative_names' => $names] + $this->input)
            ->assertCreated()->assertJsonPath('data.alternative_names', $names);
        self::assertSame($names, ProfessionSuggestion::query()->sole()->alternative_names);
    }

    public function test_invalid_branch_language_list_and_moderation_fields_are_not_accepted(): void
    {
        Sanctum::actingAs($this->employer());
        $this->postJson(self::EMPLOYER, [])->assertUnprocessable()
            ->assertJsonValidationErrors(['profession_name', 'category_id', 'subcategory_id', 'description', 'locale', 'justification']);
        foreach ([
            ['subcategory_id', $this->developer], ['subcategory_id', CatalogOccupation::find('011001')->ids['subcategory_id']],
            ['locale', 'xx-Invalid'], ['profession_name', '  '], ['profession_name', str_repeat('a', 151)],
            ['suggested_skills', ['C++', 'c++']],
            ['status', 'approved'], ['profession_id', $this->developer], ['reviewer_id', 1], ['author_id', 1],
        ] as [$field, $value]) {
            $this->postJson(self::EMPLOYER, [$field => $value] + $this->input)->assertUnprocessable()
                ->assertJsonValidationErrors($field === 'suggested_skills' ? 'suggested_skills.0' : $field);
        }
        ReferenceEntry::query()->findOrFail($this->input['subcategory_id'])->forceFill(['active' => false])->save();
        $this->postJson(self::EMPLOYER, $this->input)->assertUnprocessable()->assertJsonValidationErrors('subcategory_id');
        $this->assertSame(0, ProfessionSuggestion::query()->count());
    }

    public function test_moderation_publishes_only_after_approval_with_a_stable_local_code_and_searchable_alias(): void
    {
        $owner = $this->employer();
        Sanctum::actingAs($owner);
        $id = $this->postJson(self::EMPLOYER, $this->input)->assertCreated()->assertJsonPath('data.possible_duplicates', [])->json('data.id');
        $path = self::ADMIN.'/'.$id;
        Sanctum::actingAs($this->admin(AdminLevel::Analyst));
        $this->getJson(self::ADMIN)->assertForbidden();
        $this->patchJson($path, ['status' => 'approved'])->assertForbidden();
        $admin = $this->admin(AdminLevel::Moderator);
        Sanctum::actingAs($admin);
        $this->getJson(self::ADMIN.'?status=pending')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.justification', $this->input['justification'])->assertJsonPath('meta.per_page', 15);
        $this->patchJson($path, ['status' => 'pending'])->assertUnprocessable()->assertJsonValidationErrors('status');
        $decision = ['status' => 'approved', 'review_note' => 'Confirmed with the catalog team.'];
        $result = $this->patchJson($path, $decision)->assertOk()->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.review_note', $decision['review_note']);
        $this->assertNotNull($result->json('data.reviewed_at'));
        $profession = ReferenceEntry::query()->findOrFail($result->json('data.profession_id'));
        $this->assertSame('professions', $profession->kind);
        $this->assertSame($this->input['subcategory_id'], $profession->parent_id);
        $this->assertSame($this->input['profession_name'], $profession->name);
        $this->assertStringStartsWith('local-', $profession->code);
        $this->assertFalse(ReferenceEntry::query()->fromLpk()->whereKey($profession->id)->exists());
        $source = $profession->sourceRecords()->sole();
        $this->assertSame('moderated_suggestion', $source->source);
        $this->assertSame('urn:jobboard:profession:'.$profession->code, $source->uri);
        $this->assertSame([], $source->metadata);
        $this->assertSame('', $source->search_terms);
        $alias = $profession->synonyms()->sole();
        $this->assertSame('moderated_suggestion', $alias->source);
        $this->assertSame(OccupationAliasKind::Alternative, $alias->kind);
        $this->assertSame($this->input['locale'], $alias->locale);
        $this->assertSame($this->input['alternative_names'][0], $alias->name);
        $this->getJson('/api/v1/public/references/professions?q='.rawurlencode($this->input['alternative_names'][0]))
            ->assertOk()->assertJsonPath('data.0.id', $profession->id);
        $this->patchJson($path, $decision)->assertOk()->assertJsonPath('data.profession_id', $profession->id);
        $this->patchJson($path, ['review_note' => 'A different review.'] + $decision)->assertUnprocessable();
        Sanctum::actingAs($this->admin());
        $this->patchJson($path, $decision)->assertUnprocessable();
        Sanctum::actingAs($admin);
        $this->patchJson($path, ['status' => 'rejected', 'review_note' => 'Late change'])->assertUnprocessable();
        $this->assertSame(1, AuditLog::query()->where('action', 'profession_suggestion.approved')->count());
        $this->assertSame($admin->id, ProfessionSuggestion::query()->findOrFail($id)->reviewer_id);
        $this->getJson(self::ADMIN.'?status=pending')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::ADMIN.'?status=approved')->assertOk()->assertJsonCount(1, 'data');
        Sanctum::actingAs($owner);
        $this->postJson(self::EMPLOYER, $this->input)->assertOk()->assertJsonPath('data.status', 'approved');
        $other = ['profession_name' => mb_strtoupper($alias->name), 'alternative_names' => []] + $this->input;
        $next = $this->postJson(self::EMPLOYER, $other)->assertCreated()
            ->assertJsonPath('data.possible_duplicates.0.id', $profession->id)->json('data.id');
        Sanctum::actingAs($admin);
        $this->patchJson(self::ADMIN.'/'.$next, $decision)->assertUnprocessable()->assertJsonValidationErrors('profession_id');
        $alias->update(['active' => false]);
        $this->getJson('/api/v1/public/references/professions?q='.rawurlencode($alias->name))->assertOk()->assertJsonPath('data', []);
        $this->assertFalse(app(ProfessionSuggestions::class)->exact($alias->name, [])->exists());
        Sanctum::actingAs($owner);
        $this->postJson(self::EMPLOYER, ['justification' => 'New independent case.'] + $other)->assertCreated()->assertJsonPath('data.possible_duplicates', []);
    }

    public function test_a_disabled_managed_alias_cannot_resurface_from_an_old_source_or_a_repeated_import(): void
    {
        $profession = (new ReferenceEntry)->forceFill([
            'kind' => 'professions', 'code' => 'legacy-imaging', 'parent_id' => $this->input['subcategory_id'],
            'name' => 'Optical imaging engineer', 'active' => true,
            'labels' => json_encode(['en' => 'Optical imaging engineer'], JSON_THROW_ON_ERROR),
        ]);
        $profession->save();
        $alias = 'Photonic image specialist';
        (new ReferenceSourceRecord)->forceFill([
            'reference_id' => $profession->id, 'source' => 'esco', 'version' => '1',
            'uri' => 'urn:jobboard:legacy:imaging', 'metadata' => ['synonyms' => ['en' => [$alias]]],
            'search_terms' => OccupationIndex::terms([$alias]),
        ])->save();
        $query = app(ProfessionSuggestions::class);
        $this->assertSame([$profession->id], $query->possibleDuplicates($alias, []));
        $this->seed(ProfessionSynonymsSeeder::class);
        $this->assertTrue($query->exact($alias, [])->exists());
        $profession->synonyms()->sole()->update(['active' => false]);
        $this->seed(ProfessionSynonymsSeeder::class);
        $this->assertFalse($profession->synonyms()->sole()->active);
        $this->assertFalse($query->exact($alias, [])->exists());
        $this->assertSame([], $query->possibleDuplicates($alias, []));
        $this->getJson('/api/v1/public/references/professions?q='.rawurlencode($alias))->assertOk()->assertJsonPath('data', []);
    }

    public function test_duplicate_identification_checks_synonyms_again_at_review_and_allows_only_a_valid_link(): void
    {
        $owner = $this->employer();
        Sanctum::actingAs($owner);
        $id = $this->postJson(self::EMPLOYER, ['profession_name' => 'pRoGraMUOTojAs'] + $this->input)->assertCreated()
            ->assertJsonPath('data.possible_duplicates.0.id', $this->developer)->json('data.id');
        $another = $this->postJson(self::EMPLOYER, $this->input)->assertCreated()->json('data.id');
        $racing = $this->postJson(self::EMPLOYER, ['justification' => 'New role for another team.'] + $this->input)->assertCreated()->json('data.id');
        Sanctum::actingAs($this->admin());
        $path = self::ADMIN.'/'.$id;
        $this->patchJson($path, ['status' => 'approved'], ['Accept-Language' => 'en'])->assertUnprocessable()
            ->assertJsonValidationErrors('profession_id')->assertJsonPath('errors.profession_id.0', __('jobboard_validation.profession_duplicate', [], 'en'));
        $this->patchJson($path, ['status' => 'approved', 'profession_id' => CatalogOccupation::find('251901')->ids['profession_id']])
            ->assertUnprocessable()->assertJsonValidationErrors('profession_id');
        $this->patchJson($path, ['status' => 'approved', 'profession_id' => $this->developer])->assertOk()->assertJsonPath('data.profession_id', $this->developer);
        $this->assertSame('251203', ReferenceEntry::query()->findOrFail($this->developer)->code);
        $this->patchJson(self::ADMIN.'/'.$another, ['status' => 'approved'])->assertOk();
        $this->patchJson(self::ADMIN.'/'.$racing, ['status' => 'approved'])->assertUnprocessable()->assertJsonValidationErrors('profession_id');
        $this->assertSame(1, ReferenceEntry::query()->where('name', $this->input['profession_name'])->count());
    }

    public function test_an_author_who_later_obtains_review_permissions_cannot_review_their_own_submission(): void
    {
        $author = $this->admin();
        $suggestion = ProfessionSuggestion::factory()->create(['author_id' => $author->id]);
        $path = self::ADMIN.'/'.$suggestion->id;
        Sanctum::actingAs($author);
        $this->getJson(self::ADMIN)->assertOk();
        $this->patchJson($path, ['status' => 'approved'])->assertForbidden();
        $this->patchJson($path, ['status' => 'rejected', 'review_note' => 'I want to withdraw it.'])->assertForbidden();
        $this->assertSame(ProfessionSuggestionStatus::Pending, $suggestion->refresh()->status);
        $this->assertNull($suggestion->reviewer_id);
        Sanctum::actingAs($this->admin(AdminLevel::Moderator));
        $this->patchJson($path, ['status' => 'approved'])->assertOk()->assertJsonPath('data.status', 'approved');
    }

    public function test_unindexed_translations_and_disabled_entries_cannot_be_republished_or_leaked(): void
    {
        $entry = (new ReferenceEntry)->forceFill([
            'kind' => 'professions', 'code' => 'legacy-optics', 'parent_id' => $this->input['subcategory_id'],
            'name' => 'Optikos specialistas', 'active' => true,
            'labels' => json_encode(['lt' => 'Optikos specialistas', 'en' => 'Optical engineer'], JSON_THROW_ON_ERROR),
        ]);
        $entry->save();
        $entry->occupationTerms()->delete();
        $owner = $this->employer();
        Sanctum::actingAs($owner);
        $input = ['profession_name' => 'Optical engineer'] + $this->input;
        $id = $this->postJson(self::EMPLOYER, $input)->assertCreated()->assertJsonPath('data.possible_duplicates.0.id', $entry->id)->json('data.id');
        $entry->forceFill(['active' => false])->save();
        $this->postJson(self::EMPLOYER, $input)->assertOk()->assertJsonPath('data.possible_duplicates', []);
        $this->postJson(self::EMPLOYER, ['description' => 'Another role.'] + $input)
            ->assertCreated()->assertJsonPath('data.possible_duplicates', []);
        Sanctum::actingAs($this->admin());
        $this->patchJson(self::ADMIN.'/'.$id, ['status' => 'approved'])->assertUnprocessable()->assertJsonValidationErrors('profession_id');
        $this->patchJson(self::ADMIN.'/'.$id, ['status' => 'approved', 'profession_id' => $entry->id])->assertUnprocessable();
        $this->assertFalse((bool) ReferenceEntry::query()->findOrFail($entry->id)->active);
        $this->assertSame(0, ProfessionSuggestion::query()->whereNotNull('profession_id')->count());
    }

    public function test_hidden_branch_blocks_publication_and_rejection_preserves_the_original_suggestion(): void
    {
        $owner = $this->employer();
        Sanctum::actingAs($owner);
        $input = ['profession_name' => 'Software developer'] + $this->input;
        $id = $this->postJson(self::EMPLOYER, $input)->assertCreated()->json('data.id');
        $path = self::ADMIN.'/'.$id;
        ReferenceEntry::query()->findOrFail($this->input['subcategory_id'])->forceFill(['active' => false])->save();
        $this->postJson(self::EMPLOYER, $input)->assertUnprocessable();
        Sanctum::actingAs($this->admin());
        $this->patchJson($path, ['status' => 'approved'])->assertUnprocessable();
        $this->patchJson($path, ['status' => 'approved', 'profession_id' => $this->developer])->assertUnprocessable();
        $this->patchJson($path, ['status' => 'rejected'])->assertUnprocessable()->assertJsonValidationErrors('review_note');
        $this->patchJson($path, ['status' => 'rejected', 'profession_id' => $this->developer, 'review_note' => 'Not applicable'])->assertUnprocessable();
        $this->patchJson($path, ['status' => 'rejected', 'review_note' => 'The branch is no longer available.'])->assertOk()
            ->assertJsonPath('data.status', 'rejected')->assertJsonPath('data.profession_id', null)->assertJsonPath('data.possible_duplicates', []);
        $record = ProfessionSuggestion::query()->sole();
        $this->assertSame(ProfessionSuggestionStatus::Rejected, $record->status);
        $this->assertSame('Software developer', $record->profession_name);
        $this->assertSame(1, AuditLog::query()->where('action', 'profession_suggestion.rejected')->count());
    }

    public function test_admin_list_has_bounded_queries_and_serializes_without_extra_reads(): void
    {
        $company = Company::factory()->create();
        $create = fn () => ProfessionSuggestion::factory()->create(['company_id' => $company->id, 'author_id' => $company->user_id, 'possible_duplicate_ids' => [$this->developer]]);
        $create();
        $queries = 0;
        DB::listen(static function () use (&$queries): void {
            $queries++;
        });
        $measure = function (int $size) use (&$queries): int {
            $queries = 0;
            $page = app(ProfessionSuggestions::class)->paginate(ProfessionSuggestionStatus::Pending, 1);
            $this->assertCount($size, $page);
            $count = $queries;
            json_encode(ProfessionSuggestionResource::collection($page), JSON_THROW_ON_ERROR);
            $this->assertSame($count, $queries);

            return $count;
        };
        $measure(1);
        $initial = $measure(1);
        for ($entry = 1; $entry < 16; $entry++) {
            $create();
        }
        $measure(15);
        $this->assertSame($initial, $measure(15));
        Sanctum::actingAs($this->admin());
        $this->getJson(self::ADMIN.'?page=2')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson(self::ADMIN.'?status=bogus')->assertUnprocessable();
    }
}
