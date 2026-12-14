<?php

namespace Tests\Feature\Jobs;

use App\Enums\JobCategories\OccupationAliasKind;
use App\Enums\JobCategories\OccupationLinkKind;
use App\Models\JobCategories\OccupationReferenceLink;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobCategories\ReferenceSourceRecord;
use App\Models\Skills\Skill;
use App\Services\Jobs\ExternalReferenceMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ExternalReferenceMatcherTest extends TestCase
{
    use RefreshDatabase;

    private function reference(string $kind, string $code, string $name, array $attributes = []): ReferenceEntry
    {
        $entry = ReferenceEntry::query()->where(compact('kind', 'code'))->first() ?? new ReferenceEntry;
        $entry->forceFill($attributes + compact('kind', 'code', 'name') + ['active' => true])->save();

        return $entry;
    }

    public function test_jobstream_31845710_uses_explicit_language_licence_training_and_tasks(): void
    {
        $this->reference('languages', 'sv', 'Swedish');
        $this->reference('languages', 'en', 'English');
        $licence = $this->reference('certifications', 'driving-licence-b', 'Category B driving licence');
        $this->reference('benefits', 'company-car', 'Company car');
        $this->reference('benefits', 'professional-training', 'Professional training');
        $driving = Skill::factory()->create(['name' => 'drive vehicles']);
        $service = Skill::factory()->create(['name' => 'communicate with customers']);
        Skill::factory()->create(['name' => 'sales activities']);
        Skill::factory()->create(['name' => 'contact customers'])->synonyms()->create(['name' => 'communicate with customers']);
        Skill::factory()->create(['name' => 'augmented reality'])->synonyms()->create(['name' => 'AR']);
        $matcher = new ExternalReferenceMatcher;
        $result = $matcher->match('SE', ['driving_licenses' => ['B', 'B']], implode("\n", [
            'Du kör vår bil mellan butiker, möter kunder.',
            'Vi står för allt: utbildning, bil, våg, verktyg.',
            'Du har B-körkort och pratar svenska obehindrat.',
            'Erfarenhet av försäljning är ett plus, men inget krav.',
        ]), null);
        $this->assertSame(['sv'], $result['languages']);
        $this->assertSame([$licence->id], $result['certifications']);
        $this->assertEqualsCanonicalizing(['company-car', 'professional-training'], $result['benefits']);
        $this->assertEqualsCanonicalizing([$driving->id, $service->id], $result['skills']);
    }

    public function test_translated_aliases_resolve_only_active_native_records_without_per_ad_queries(): void
    {
        $excel = Skill::factory()->create(['name' => 'Excel']);
        $excel->synonyms()->create(['name' => 'XLSX']);
        $skill = $this->reference('skills', 'excel', 'Excel', [
            'native_id' => $excel->id, 'labels' => json_encode(['fr' => 'Tableur Excel']),
        ]);
        ReferenceSourceRecord::query()->forceCreate([
            'reference_id' => $skill->id, 'source' => 'esco', 'version' => '1', 'uri' => 'urn:skills:excel',
            'search_terms' => "Kalkylblad\x1fDarbgrāmata", 'metadata' => [],
        ]);

        $other = Skill::factory()->create(['name' => 'Archived']);
        $other->synonyms()->create(['name' => 'Old skill']);
        $this->reference('skills', 'archived', 'Archived', ['native_id' => $other->id, 'active' => false]);
        $this->reference('languages', 'lv', 'Latvian', ['labels' => json_encode(['lv' => 'Latviešu'])]);
        $this->reference('languages', 'lt', 'Lithuanian', ['active' => false]);
        $this->reference('education_levels', 'master', 'Master');
        $cert = $this->reference('certifications', 'cka', 'Certified Kubernetes Administrator');
        $cert->synonyms()->create(['name' => 'Kubekluster', 'locale' => 'sv', 'kind' => OccupationAliasKind::Local, 'source' => 'editor']);
        $matcher = new ExternalReferenceMatcher;
        $expected = [
            'languages' => ['lv'], 'skills' => [$excel->id], 'certifications' => [$cert->id], 'education_level' => 'master',
        ];
        foreach (['Tableur Excel', 'XLSX', 'Kalkylblad', 'Darbgrāmata'] as $label) {
            $result = $matcher->match('LV', [
                '_languages' => ['Latviešu valoda B2', 'Lithuanian'], '_skills' => [$label, 'Old skill', 'Archived'],
                '_certifications' => ['Kubekluster', 'CKA'], '_education' => ['Maģistrs'],
            ], '', null);
            $this->assertEquals($expected, $result);
        }

        DB::enableQueryLog();
        try {
            for ($i = 0; $i < 100; $i++) {
                $matcher->match('LV', ['_skills' => ['XLSX']], 'Latviešu valodas zināšanas. Maģistra grāds.', null);
            }
            $this->assertSame([], DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
        }
    }

    public function test_explicit_baltic_requirements_and_benefits_follow_the_current_dictionary(): void
    {
        $this->reference('languages', 'lt', 'Lithuanian', ['labels' => json_encode(['lt' => 'Lietuvių'])]);
        $this->reference('languages', 'lv', 'Latvian', ['labels' => json_encode(['lv' => 'Latviešu'])]);
        $this->reference('languages', 'en', 'English', ['labels' => json_encode(['lt' => 'Anglų', 'lv' => 'Angļu'])]);
        $licence = $this->reference('certifications', 'driving-licence-ce', 'Category CE driving licence');
        $code = $this->reference('certifications', 'code-95', 'Driver CPC');
        $this->reference('education_levels', 'vocational', 'Vocational education');
        $this->reference('benefits', 'health_insurance', 'Health insurance');
        $this->reference('benefits', 'accommodation-support', 'Accommodation support');
        $this->reference('benefits', 'meals-provided', 'Meals provided');
        $this->reference('benefits', 'commuter_support', 'Commuter support', ['active' => false]);
        $matcher = new ExternalReferenceMatcher;
        $result = $matcher->match('LT', [
            'driving_licenses' => ['CE', 'XX'], 'accommodation_provided' => true, 'commute_paid' => true, 'meals_provided' => true,
        ], 'Lietuvių kalbos mokėjimas. Anglų kalba neprivaloma. Reikia 95 kodo. Suteikiame sveikatos draudimą.', null);
        $this->assertSame(['lt'], $result['languages']);
        $this->assertEqualsCanonicalizing([$licence->id, $code->id], $result['certifications']);
        $this->assertEqualsCanonicalizing(['health_insurance', 'accommodation-support', 'meals-provided'], $result['benefits']);
        $result = $matcher->match('LV', [], 'Latviešu un angļu valodas zināšanas. Nepieciešama profesionālā vidējā izglītība.', null);
        $this->assertSame(['lv', 'en'], $result['languages']);
        $this->assertSame('vocational', $result['education_level']);
    }

    public function test_unsupported_ambiguous_and_negated_claims_are_omitted(): void
    {
        $this->reference('languages', 'sv', 'Swedish');
        $this->reference('benefits', 'company-car', 'Company car');
        $this->reference('certifications', 'adr', 'ADR');
        $this->reference('education_levels', 'master', 'Master');
        $this->reference('education_levels', 'bachelor', 'Bachelor');
        foreach (['PHP', 'Python'] as $name) {
            Skill::factory()->create(['name' => $name])->synonyms()->create(['name' => 'Ambiguous']);
        }

        $matcher = new ExternalReferenceMatcher;
        $this->assertSame([], $matcher->match('SE', [
            '_skills' => ['Ambiguous', 'Unknown'], 'driving_licenses' => ['XX'], 'meals_provided' => false,
        ], 'Svenska kunder. Svenska krävs inte. Ingen tjänstebil. ADR behövs ej. Ingen erfarenhet av PHP krävs. Bachelor eller master.', null));
        $this->assertSame([], $matcher->match('LT', [], 'ADR nereikalaujama. PHP patirtis nebūtina. Tarnybinis automobilis nesuteikiamas.', null));
        $this->assertSame([], $matcher->match('LV', [], 'Python pieredze nav nepieciešama. Dienesta auto netiek piedāvāts.', null));
    }

    public function test_the_import_scope_shares_one_index_and_subsequent_scopes_read_updated_entries(): void
    {
        $skill = Skill::factory()->create(['name' => 'have computer literacy']);
        $ref = $this->reference('skills', 'literacy', $skill->name, ['native_id' => $skill->id]);
        $matcher = app(ExternalReferenceMatcher::class);
        $this->assertSame($matcher, app(ExternalReferenceMatcher::class));
        $this->assertSame(['skills' => [$skill->id]], $matcher->match('LT', ['_skills' => ['Darbo kompiuteriu įgūdžiai']], '', null));
        $this->assertSame(['skills' => [$skill->id]], $matcher->match('LV', [], 'Datorprasmes.', null));
        $this->assertSame(['skills' => [$skill->id]], $matcher->match('SE', [], 'God datorvana.', null));

        $ref->forceFill(['active' => false])->save();
        $this->app->forgetScopedInstances();
        $this->assertSame([], app(ExternalReferenceMatcher::class)->match('LV', [], 'Datorprasmes.', null));
    }

    public function test_specialization_requires_an_explicit_unambiguous_match_within_the_given_profession(): void
    {
        $role = $this->reference('professions', 'developer', 'Developer');
        $other = $this->reference('professions', 'analyst', 'Analyst');
        $position = $this->reference('positions', 'developer-mobile', 'Mobile developer', ['parent_id' => $role->id]);
        $this->reference('positions', 'developer-senior', 'Senior developer', ['parent_id' => $role->id, 'active' => false]);
        $narrower = $this->reference('professions', 'developer-web', 'Web developer');
        OccupationReferenceLink::query()->forceCreate([
            'occupation_id' => $narrower->id, 'reference_id' => $role->id, 'kind' => OccupationLinkKind::Broader, 'enabled' => true,
        ]);
        $matcher = new ExternalReferenceMatcher;
        $this->assertSame([], $matcher->match('LV', [], 'Mobile developer', $other->id));
        $this->assertSame([], $matcher->match('LV', [], 'Senior developer', $role->id));
        $this->assertSame([], $matcher->match('LV', [], 'Mobile developer, web developer', $role->id));
        $this->assertSame(['specialization_id' => $position->id], $matcher->match('LV', [], 'Mobile developer', $role->id));
        $this->assertSame(['specialization_id' => $narrower->id], $matcher->match('LV', [], 'Web developer', $role->id));
    }
}
