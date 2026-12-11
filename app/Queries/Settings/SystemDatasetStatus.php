<?php

namespace App\Queries\Settings;

use App\Models\Geography\Country;
use App\Models\Icons\IconEntry;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Localization\ManagedLocale;
use App\Models\Settings\JobDetailSection;
use App\Models\Settings\PlatformSetting;
use App\Models\Settings\Theme;
use App\Services\Geography\ImportGeographyDataset;
use App\Support\Icons\TablerIconCatalog;
use App\Support\Settings\Sections\JobDetailSectionLayout;
use App\Support\Settings\SystemSeedCatalog;
use App\Support\Settings\Theme\ThemePalette;
use Illuminate\Support\Facades\DB;

final class SystemDatasetStatus
{
    /**
     * @return array{complete: bool, datasets: list<array{code: string, version: ?string, expected: int, present: int, missing: list<string>}>}
     */
    public function read(): array
    {
        $locales = SystemSeedCatalog::languages();
        $icons = TablerIconCatalog::manifest();
        $geography = new ImportGeographyDataset(null);
        $referenceKeys = [];
        foreach (SystemSeedCatalog::references() as $kind => $entries) {
            foreach (array_keys($entries) as $code) {
                $referenceKeys[] = $kind.':'.$code;
            }
        }

        $datasets = DB::transaction(fn (): array => [
            $this->dataset('settings', array_keys(PlatformSetting::defaults()), PlatformSetting::query()->pluck('key')->all()),
            $this->dataset('languages', array_keys($locales['locales']), ManagedLocale::query()->pluck('code')->all(), $locales['version']),
            $this->dataset('references', $referenceKeys, ReferenceEntry::query()->get(['kind', 'code'])
                ->map(static fn (ReferenceEntry $row): string => $row->kind.':'.$row->code)->all()),
            $this->dataset('countries', array_keys($geography->countries()), Country::query()->pluck('code')->all(), $geography->version()),
            $this->dataset('icons', array_column($icons['icons'], 'code'), IconEntry::query()
                ->where('library', TablerIconCatalog::LIBRARY)->pluck('code')->all(), $icons['version']),
            $this->dataset('themes', [Theme::LIGHT], Theme::query()->where('code', Theme::LIGHT)
                ->whereHas('publications')->pluck('code')->all(), substr(hash('sha256', json_encode(ThemePalette::resolve()->tokens(), JSON_THROW_ON_ERROR)), 0, 12)),
            $this->dataset('job-detail-sections', JobDetailSectionLayout::keys(), $this->installedJobDetailSections(),
                substr(hash('sha256', implode(',', JobDetailSectionLayout::keys())), 0, 12)),
        ]);

        return [
            'complete' => array_all($datasets, static fn (array $dataset): bool => $dataset['missing'] === []),
            'datasets' => $datasets,
        ];
    }

    /** @return list<string> */
    private function installedJobDetailSections(): array
    {
        $stored = JobDetailSection::query()->find(JobDetailSection::PAGE)?->getAttribute('sections');

        return is_array($stored) ? JobDetailSectionLayout::installedKeys($stored) : [];
    }

    /**
     * @param  list<string>  $expected
     * @param  list<string>  $installed
     * @return array{code: string, version: ?string, expected: int, present: int, missing: list<string>}
     */
    private function dataset(string $code, array $expected, array $installed, ?string $version = null): array
    {
        $missing = array_values(array_diff($expected, $installed));
        sort($missing, SORT_STRING);

        return [
            'code' => $code,
            'version' => $version,
            'expected' => count($expected),
            'present' => count($expected) - count($missing),
            'missing' => $missing,
        ];
    }
}
