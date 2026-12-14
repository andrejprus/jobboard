<?php

namespace Tests\Feature\JobCategories;

use App\Enums\JobCategories\OccupationLinkKind;
use App\Models\JobCategories\OccupationReferenceLink;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobCategories\ReferenceSourceRecord;
use App\Services\JobCategories\LpkDataset;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class ProfessionFilterTest extends TestCase
{
    use RefreshDatabase;

    private function entry(string $kind, string $name, ?object $parent = null): object
    {
        return app(ReferenceCatalog::class)->write($kind, null, [
            'name' => $name, 'parent_id' => $parent?->registry_id, 'labels' => ['en' => $name],
        ]);
    }

    private function search(array $query, string $kind = 'professions'): TestResponse
    {
        return $this->getJson(route('audience.public.references.index', ['kind' => $kind, 'locale' => 'en', ...$query], false));
    }

    private function link(object $profession, object $branch, bool $enabled = true): void
    {
        OccupationReferenceLink::query()->forceCreate([
            'occupation_id' => $profession->id, 'reference_id' => $branch->registry_id,
            'kind' => OccupationLinkKind::Category, 'enabled' => $enabled,
        ]);
    }

    public function test_picker_groups_translated_names_before_paging_and_preserves_every_matching_identifier(): void
    {
        $law = $this->entry('categories', 'Legal services');
        $branch = $this->entry('subcategories', 'Legal team', $law);
        $other = $this->entry('subcategories', 'Court', $law);
        $lower = app(ReferenceCatalog::class)->write('professions', null, [
            'name' => 'lawyer', 'parent_id' => $branch->registry_id, 'labels' => ['en' => 'lawyer', 'lt' => 'advokatas'],
        ]);
        $upper = app(ReferenceCatalog::class)->write('professions', null, [
            'name' => 'Advocate', 'parent_id' => $other->registry_id, 'labels' => ['en' => 'Advocate', 'lt' => 'Advokatas'],
        ]);
        app(ReferenceCatalog::class)->write('professions', null, [
            'name' => 'Solicitor', 'parent_id' => $branch->registry_id, 'labels' => ['en' => 'Solicitor', 'lt' => 'Solicitor'],
        ]);
        $query = ['group_names' => 1, 'locale' => 'lt'];
        $this->search($query + ['per_page' => 1])->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.last_page', 2)->assertJsonPath('data.0.name', 'Advokatas')
            ->assertJsonPath('data.0.profession_ids', [$upper->id, $lower->id]);
        $this->search($query + ['per_page' => 1, 'page' => 2])->assertOk()->assertJsonPath('data.0.name', 'Solicitor');
        $this->search($query + ['q' => 'lawyer'])->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $lower->id)->assertJsonPath('data.0.profession_ids', [$lower->id, $upper->id]);
        $this->search($query + ['subcategory_ids' => [$branch->id], 'q' => 'advokatas'])->assertOk()
            ->assertJsonPath('data.0.id', $lower->id)->assertJsonMissingPath('data.0.profession_ids');
        $this->search($query + ['ids' => [$lower->id, $upper->id]])->assertOk()->assertJsonCount(2, 'data');
        $this->search(['group_names' => 1])->assertOk()->assertJsonPath('meta.total', 3);
        $this->search(['locale' => 'lt'])->assertOk()->assertJsonPath('meta.total', 3);
    }

    public function test_picker_normalizes_unicode_case_and_spaces_but_preserves_diacritics_and_punctuation(): void
    {
        $branch = $this->entry('subcategories', 'Design team', $this->entry('categories', 'Design'));
        foreach (["Cafe\u{301}  designer", 'CAFÉ designer', 'café designer', 'Cafe designer', 'Cafe designer+'] as $i => $name) {
            app(ReferenceCatalog::class)->write('professions', null, [
                'code' => 'design-'.$i, 'name' => $name, 'parent_id' => $branch->registry_id, 'labels' => ['en' => $name],
            ]);
        }
        $this->search(['group_names' => 1])->assertOk()->assertJsonPath('meta.total', 3);
        $this->search(['group_names' => 0])->assertOk()->assertJsonPath('meta.total', 5);
    }

    public function test_selected_branches_narrow_only_their_own_categories_before_search_and_pagination(): void
    {
        $other = $this->entry('categories', 'Manufacturing');
        $tools = $this->entry('subcategories', 'Tools', $other);
        $design = $this->entry('categories', 'Design');
        $this->assertNotSame($design->registry_id, $design->id);
        $graphic = $this->entry('subcategories', 'Graphics', $design);
        $sound = $this->entry('subcategories', 'Sound', $design);
        $science = $this->entry('categories', 'Science');
        $optics = $this->entry('subcategories', 'Optics', $science);

        $art = $this->entry('professions', 'Art editor', $graphic);
        $audio = $this->entry('professions', 'Audio editor', $sound);
        $light = $this->entry('professions', 'Light editor', $optics);
        $theory = $this->entry('professions', 'Theoretician', $science);
        $tool = $this->entry('professions', 'Tool editor', $tools);
        $this->link($tool, $graphic);
        $this->link($light, $graphic);
        $this->link($audio, $graphic, false);
        $this->link($this->entry('professions', 'Archive editor', $tools), $science, false);

        $selection = ['category_ids' => [$science->id, $design->id], 'subcategory_ids' => [$graphic->id]];
        $results = $this->search($selection)->assertOk()->assertJsonPath('meta.total', 4);
        $this->assertSame([$art->id, $light->id, $theory->id, $tool->id], array_column($results->json('data'), 'id'));
        $this->search($selection + ['q' => 'editor', 'per_page' => 2])->assertOk()
            ->assertJsonPath('meta.total', 3)->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('data.0.id', $art->id)->assertJsonPath('data.1.id', $light->id);
        $this->search($selection + ['q' => 'editor', 'per_page' => 2, 'page' => 2, 'include_paths' => 1])->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $tool->id)
            ->assertJsonCount(1, 'data.0.paths')->assertJsonPath('data.0.category_id', $design->id)
            ->assertJsonPath('data.0.subcategory_id', $graphic->id)
            ->assertJsonPath('data.0.related_category_ids', [$other->id, $design->id]);
        $this->search(['subcategory_ids' => [$graphic->id], 'ids' => [$tool->id, $audio->id]])->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $tool->id);
        $this->search(['category_ids' => [$design->id], 'q' => 'Audio'])->assertOk()
            ->assertJsonPath('data.0.id', $audio->id);
        $this->search($selection + ['parent_id' => $sound->id])->assertOk()->assertJsonCount(0, 'data');
        $this->search(['q' => 'Audio'])->assertOk()->assertJsonPath('data.0.id', $audio->id);
    }

    public function test_invalid_hidden_or_unrelated_paths_are_rejected_only_in_the_public_profession_selector(): void
    {
        $root = $this->entry('categories', 'Water');
        $other = $this->entry('categories', 'Energy');
        $branch = $this->entry('subcategories', 'Rivers', $root);
        $hidden = $this->entry('professions', 'River biologist', $branch);
        $this->link($hidden, $other);
        foreach ([
            ['category_ids' => 'bad'], ['category_ids' => [0]], ['category_ids' => [$root->id, $root->id]],
            ['subcategory_ids' => [$hidden->id]], ['subcategory_ids' => [1 => $branch->id]],
            ['category_ids' => [$other->id], 'subcategory_ids' => [$branch->id]],
        ] as $invalid) {
            $this->search($invalid)->assertUnprocessable();
        }
        ReferenceEntry::query()->findOrFail($root->registry_id)->forceFill(['active' => false])->save();
        $this->search(['category_ids' => [$root->id]])->assertUnprocessable()->assertJsonValidationErrors('category_ids');
        $this->search(['subcategory_ids' => [$branch->id]])->assertUnprocessable()->assertJsonValidationErrors('subcategory_ids');
        $this->search(['category_ids' => [$other->id]])->assertOk()->assertJsonCount(0, 'data');
        $this->search(['category_ids' => 'ignored', 'ids' => [$other->id]], 'categories')->assertOk()
            ->assertJsonPath('data.0.id', $other->id);
    }

    public function test_cached_pages_are_distinct_for_roots_and_branches_and_follow_visibility_changes(): void
    {
        $root = $this->entry('categories', 'Engineering');
        $other = $this->entry('categories', 'Research');
        $water = $this->entry('subcategories', 'Hydraulics', $root);
        $power = $this->entry('subcategories', 'Power', $root);
        $engineer = $this->entry('professions', 'Hydraulic engineer', $water);
        $technician = $this->entry('professions', 'Power technician', $power);
        $scientist = $this->entry('professions', 'Research scientist', $other);
        ReferenceSourceRecord::query()->forceCreate([
            'reference_id' => $engineer->id, 'source' => LpkDataset::SOURCE, 'version' => 'fixture',
            'uri' => 'urn:fixture:hydraulics', 'classification_code' => '214201', 'metadata' => [],
        ]);

        $all = ['category_ids' => [$root->id]];
        $hydraulics = $all + ['subcategory_ids' => [$water->id]];
        $this->search($all)->assertOk()->assertJsonPath('meta.total', 2);
        $this->search(['category_ids' => [$other->id]])->assertOk()->assertJsonPath('data.0.id', $scientist->id);
        $this->search($hydraulics)->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $engineer->id);
        $this->search($all + ['subcategory_ids' => [$power->id]])->assertOk()->assertJsonPath('data.0.id', $technician->id);
        $this->search($hydraulics)->assertOk()->assertJsonPath('data.0.id', $engineer->id);
        $this->search($all + ['catalog' => 1])->assertOk()->assertJsonPath('meta.total', 1);
        foreach (['taxonomy.professions.index', 'taxonomy.professions.search'] as $name) {
            $this->getJson(route($name, $hydraulics, false))->assertOk()
                ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $engineer->id);
        }
        ReferenceEntry::query()->findOrFail($engineer->id)->forceFill(['active' => false])->save();
        $this->search($hydraulics)->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_many_selected_branches_are_checked_in_batches_and_do_not_limit_the_result_to_one_page(): void
    {
        $category = $this->entry('categories', 'Apparel');
        $branches = [];
        $roles = [];
        foreach (range(10, 34) as $number) {
            $branch = $this->entry('subcategories', 'Textiles '.$number, $category);
            $branches[] = $branch->id;
            $roles[] = $this->entry('professions', 'Designer '.$number, $branch)->id;
        }
        $filter = ['category_ids' => [$category->id], 'include_paths' => 1];
        $queries = 0;
        DB::listen(static function () use (&$queries): void {
            $queries++;
        });

        $this->search($filter + ['subcategory_ids' => [$branches[0]]])->assertOk()->assertJsonPath('meta.total', 1);
        $single = $queries;
        $queries = 0;
        $selection = $filter + ['subcategory_ids' => $branches];
        $first = $this->search($selection)->assertOk()->assertJsonPath('meta.total', count($roles));
        $this->assertLessThanOrEqual($single, $queries);
        $last = $this->search($selection + ['page' => 2])->assertOk()->assertJsonPath('meta.last_page', 2);
        $this->assertSame($roles, array_column([...$first->json('data'), ...$last->json('data')], 'id'));
    }
}
