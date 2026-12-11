<?php

namespace App\Services\Companies;

use App\Enums\Companies\CompanySize;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyCatalogSelection;
use App\Models\Companies\CompanyDocument;
use App\Models\Companies\CompanyOffice;
use App\Models\Companies\CompanyProfile;
use App\Models\JobCategories\ReferenceEntry;
use App\Services\Localization\EnumTranslationRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class CompanyAudit
{
    /** Keep this list aligned with the editable company reference groups. */
    public const array CATALOGS = ['industries', 'legal_forms', 'ownership_types', 'business_models', 'benefits', 'benefit_categories',
        'technology_categories', 'technologies', 'technology_specializations', 'culture_attributes', 'workplace_facilities',
        'social_platforms', 'department_templates', 'hiring_stage_templates', 'company_certification_types', 'languages', 'contract_types'];

    public function fields(): array
    {
        return collect([new Company, new CompanyProfile, new CompanyOffice, new CompanyDocument])->mapWithKeys(fn ($model) => [
            class_basename($model) => Schema::getColumns($model->getTable()),
        ])->all();
    }

    public function coverage(): array
    {
        $demo = Company::query()->whereRelation('user', 'is_demo', true);
        $stats = [
            'companies' => Company::query()->count(),
            'demo_companies' => (clone $demo)->count(),
            'demo_with_profile' => (clone $demo)->has('publicProfile')->count(),
            'demo_with_logo' => (clone $demo)->whereNotNull('logo')->count(),
        ];
        foreach (['offices', 'members', 'departments', 'contacts', 'socialLinks', 'hiringStages', 'jobs', 'applications', 'interviews', 'documents'] as $name) {
            if (! method_exists(Company::class, $name)) {
                continue;
            }
            $stats['demo_'.$name] = (int) (clone $demo)->withCount($name)->lazyById(100)->sum(Str::snake($name).'_count');
        }
        $stats['catalogs'] = collect(self::CATALOGS)->mapWithKeys(fn (string $kind) => [
            $kind => ReferenceEntry::query()->where('kind', $kind)->count(),
        ])->all();

        return $stats;
    }

    public function relationships(): array
    {
        return [
            'offices_without_company' => CompanyOffice::query()->doesntHave('company')->count(),
            'offices_with_another_country_region' => CompanyOffice::query()->whereNotNull('region_id')->whereDoesntHave(
                'region', fn (Builder $region) => $region->whereColumn($region->getModel()->qualifyColumn('country_id'), new CompanyOffice()->qualifyColumn('country_id')),
            )->count(),
            'offices_with_another_region_city' => CompanyOffice::query()->whereNotNull('city_id')->whereNotNull('region_id')->whereDoesntHave(
                'city', fn (Builder $city) => $city->whereColumn($city->getModel()->qualifyColumn('region_id'), new CompanyOffice()->qualifyColumn('region_id')),
            )->count(),
            'documents_without_company' => CompanyDocument::query()->doesntHave('company')->count(),
            'catalog_selections_without_reference' => CompanyCatalogSelection::query()->doesntHave('reference')->count(),
        ];
    }

    public function translations(): array
    {
        $registry = app(EnumTranslationRegistry::class);
        $localeFiles = glob(lang_path('*/enums.php'));
        $localeCodes = array_map(fn (string $file): string => basename(dirname($file)), $localeFiles);
        $missing = $registry->missingInstalledLabels(lang_path());
        $companyMissing = array_map(static fn ($keys) => array_values(array_filter($keys, static fn (string $key): bool => str_starts_with($key, 'enums.company_') || str_starts_with($key, 'enums.salary_'))), $missing);
        $catalogGaps = [];
        foreach (ReferenceEntry::query()->whereIn('kind', self::CATALOGS)->where('active', true)
            ->select(['id', 'kind', 'labels'])->lazyById(200) as $entry) {
            $labels = is_string($entry->labels) ? json_decode($entry->labels, true, flags: JSON_THROW_ON_ERROR) : (array) $entry->labels;
            foreach ($localeCodes as $code) {
                if (! filled($labels[$code] ?? null)) {
                    $count = $catalogGaps[$entry->kind][$code] ?? 0;
                    $catalogGaps[$entry->kind][$code] = $count + 1;
                }
            }
        }

        return ['locales' => $localeCodes, 'missing_enum_labels' => array_filter($companyMissing), 'catalog_translation_gaps' => $catalogGaps];
    }

    public function media(): array
    {
        $disk = Storage::disk('local');
        $count = 0;
        $missing = 0;
        foreach (CompanyProfile::query()->select(['company_id', 'media'])->lazyById(100, 'company_id') as $profile) {
            foreach (array_keys($profile->media ?? []) as $file) {
                $count++;
                $missing += $disk->missing(CompanyMedia::path($profile->company_id, $file)) ? 1 : 0;
            }
        }

        return ['tracked_images' => $count, 'missing_image_files' => $missing];
    }

    public function documents(): array
    {
        $disk = Storage::disk('local');
        $count = 0;
        $missing = 0;
        $wrongSize = 0;
        foreach (CompanyDocument::query()->select(['id', 'path', 'size_bytes'])->lazyById(100) as $file) {
            $count++;
            if ($disk->missing($file->path)) {
                $missing++;
            } elseif ($disk->size($file->path) !== (int) $file->size_bytes) {
                $wrongSize++;
            }
        }

        return ['files' => $count, 'missing_files' => $missing, 'byte_count_mismatches' => $wrongSize];
    }

    public function duplicates(): array
    {
        $previous = null;
        $duplicates = 0;
        foreach (Company::query()->whereNotNull('slug')->orderBy('slug')->cursor() as $company) {
            $duplicates += $company->slug === $previous ? 1 : 0;
            $previous = $company->slug;
        }

        return ['duplicate_slugs' => $duplicates];
    }

    public function validate(): array
    {
        $mismatched = 0;
        foreach (CompanyProfile::query()->whereNotNull('employee_count')->whereNotNull('size')
            ->select(['company_id', 'employee_count', 'size'])->lazyById(200, 'company_id') as $profile) {
            $mismatched += CompanySize::tryFrom($profile->size)?->employeeRange() !== null && CompanySize::forEmployees($profile->employee_count)?->value !== $profile->size ? 1 : 0;
        }

        return [...$this->relationships(), ...$this->duplicates(), 'inconsistent_employee_groups' => $mismatched,
            'missing_image_files' => $this->media()['missing_image_files'], 'missing_document_files' => $this->documents()['missing_files']];
    }
}
