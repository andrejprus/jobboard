<?php

namespace Database\Seeders;

use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobCategories\ReferenceSourceRecord;
use App\Support\Settings\EscoDataset;
use App\Support\Settings\ReferenceSearchTerms;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CompanyIndustryClassificationSeeder extends Seeder
{
    private const SOURCE = 'nace-2-1';

    public function run(): void
    {
        $dataset = EscoDataset::open(database_path('data/occupations'));
        $rows = iterator_to_array($dataset->records('nace'), false);
        $installed = ReferenceSourceRecord::query()->where('source', self::SOURCE)->pluck('reference_id', 'uri')->all();
        $new = array_filter($rows, fn (array $row): bool => ! isset($installed[$row['uri']]));
        if ($new === []) {
            return;
        }

        $translations = json_decode(file_get_contents(database_path('data/company-management/nace-language-drafts.json')), true, flags: JSON_THROW_ON_ERROR)['codes'];

        DB::transaction(function () use ($new, $installed, $translations, $dataset): void {
            $all = $installed;
            $now = now();
            foreach (array_chunk($new, 60) as $group) {
                $entries = [];
                foreach ($group as $row) {
                    $labels = $row['labels'] + array_filter($translations[$row['code']] ?? []);
                    $entries[] = [
                        'kind' => 'industries',
                        'code' => $this->code($row['uri']),
                        'name' => $labels['en'],
                        'labels' => $this->json($labels),
                        'search_terms' => ReferenceSearchTerms::flatten($labels),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
                ReferenceEntry::query()->insertOrIgnore($entries);
                $ids = ReferenceEntry::query()->where('kind', 'industries')->whereIn('code', array_column($entries, 'code'))->pluck('id', 'code');

                $identities = [];
                foreach ($group as $row) {
                    $all[$row['uri']] = $ids->get($this->code($row['uri']));
                    $identities[] = [
                        'reference_id' => $all[$row['uri']],
                        'source' => self::SOURCE,
                        'version' => $dataset->version(),
                        'uri' => $row['uri'],
                        'classification_code' => $row['code'],
                        'metadata' => $this->json([
                            'parents' => $row['parents'] ?? [],
                            'machine_translated_locales' => array_keys(array_filter($translations[$row['code']] ?? [])),
                        ]),
                        'search_terms' => ReferenceSearchTerms::flatten($row['synonyms'] ?? []),
                    ];
                }
                ReferenceSourceRecord::query()->insertOrIgnore($identities);
            }

            foreach ($new as $row) {
                $parentId = $all[$row['parents'][0] ?? ''] ?? null;
                if ($parentId !== null) {
                    ReferenceEntry::query()->whereKey($all[$row['uri']])->whereNull('parent_id')->update(['parent_id' => $parentId]);
                }
            }
        }, attempts: 3);
    }

    private function code(string $uri): string
    {
        return 'nace-'.strtolower(Str::afterLast($uri, '/'));
    }

    private function json(array $labels): string
    {
        return json_encode((object) $labels, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
