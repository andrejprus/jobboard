<?php

namespace Database\Seeders;

use App\Models\Geography\Country;
use App\Models\JobCategories\JobType;
use App\Models\JobCategories\ReferenceEntry;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Database\Seeder;
use RuntimeException;

final class CompanyReferencesSeeder extends Seeder
{
    public function run(): void
    {
        $dataset = json_decode(file_get_contents(database_path('data/company-management/reference-catalog.json')), true, flags: JSON_THROW_ON_ERROR);
        $languageRegistry = json_decode(file_get_contents(database_path('data/system/locales.json')), true, flags: JSON_THROW_ON_ERROR);
        $locales = array_keys($languageRegistry['locales']);
        $countries = Country::query()->pluck('id', 'code');
        $entries = $dataset['entries'];
        $compiled = [];

        foreach ($entries as $row) {
            $kind = $row['kind'];
            $code = $row['code'];
            $labels = $row['labels'];
            if (isset($compiled[$kind][$code]) || ! in_array($kind, ReferenceCatalog::KINDS, true)
                || array_diff($locales, array_keys($labels)) !== [] || ! filled($labels['en'] ?? null)) {
                throw new RuntimeException("Invalid company reference {$kind}:{$code}.");
            }

            $parentId = null;
            if ($row['parent'] !== null) {
                [$parentKind, $parentCode] = explode(':', $row['parent'], 2);
                $parentId = $compiled[$parentKind][$parentCode]
                    ?? ReferenceEntry::query()->where(['kind' => $parentKind, 'code' => $parentCode])->soleValue('id');
            }
            $countryId = $row['country'] === null ? null : $countries->get($row['country']);
            if ($row['country'] !== null && $countryId === null) {
                throw new RuntimeException("Missing country {$row['country']} for reference {$code}.");
            }
            $native = $kind === 'employment_types' ? JobType::query()->firstOrCreate(['slug' => $code], ['name' => $labels['en']]) : null;
            $reference = ReferenceEntry::unguarded(fn () => ReferenceEntry::query()->firstOrCreate(
                ['kind' => $kind, 'code' => $code],
                [
                    'name' => $native->name ?? $labels['en'],
                    'native_id' => $native?->id,
                    'labels' => $this->json($labels),
                    'parent_id' => $parentId,
                    'country_id' => $countryId,
                    'default_icon_code' => $row['icon'],
                    'sort_order' => $row['sort'],
                    'description' => $row['description_labels']['en'] ?? null,
                    'description_labels' => $this->json($row['description_labels']),
                ],
            ));
            $compiled[$kind][$code] = $reference->getKey();
        }
    }

    private function json(array $translations): string
    {
        return json_encode((object) $translations, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
