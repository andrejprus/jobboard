<?php

namespace App\Services\Localization;

use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use stdClass;

final class ManagedLanguage
{
    public const CODE = '[a-z]{2,3}(?:-[a-zA-Z]{2,4})?';

    public function adminCatalog(): Collection
    {
        return $this->coverages(DB::table('managed_languages')->orderByDesc('is_default')->orderBy('code')->get());
    }

    public function publicCatalog(): Collection
    {
        return DB::table('managed_languages')->where('active', true)
            ->orderByDesc('is_default')->orderBy('code')->get(['code', 'name', 'is_default']);
    }

    public function requireAvailable(string $locale, bool $public = false): void
    {
        abort_unless(DB::table('managed_languages')->where('code', $locale)
            ->when($public, fn ($query) => $query->where('active', true))->exists(), 404);
    }

    public function version(string $locale, ?int $number = null): array
    {
        return [
            ...$this->translationPayload($locale, $number),
            'versions' => DB::table('translation_versions')->where('locale', $locale)->latest('version')
                ->limit(100)->get(['version', 'actor_id', 'created_at']),
        ];
    }

    public function publishedVersion(string $locale): array
    {
        $this->requireAvailable($locale, public: true);

        return $this->translationPayload($locale);
    }

    private function translationPayload(string $locale, ?int $number = null): array
    {
        $version = $this->latest($locale, $number);
        abort_if($number !== null && $version === null, 404);

        return ['locale' => $locale, 'version' => $version->version ?? 0, 'entries' => (object) $this->entries($version)];
    }

    public function latest(string $locale, ?int $version = null): ?stdClass
    {
        return DB::table('translation_versions')->where('locale', $locale)
            ->when($version, fn ($q) => $q->where('version', $version))
            ->latest('version')->first(['version', 'entries', 'created_at']);
    }

    public function entries(?stdClass $version): array
    {
        return $version ? json_decode($version->entries, true, flags: JSON_THROW_ON_ERROR) : [];
    }

    public function baseline(): array
    {
        return $this->installedEntries('en');
    }

    public function coverage(stdClass $language): array
    {
        return $this->coverages(collect([$language]))->sole();
    }

    /**
     * @param  Collection<int, stdClass>  $languages
     * @return Collection<int, array>
     */
    public function coverages(Collection $languages): Collection
    {
        $defaultLocale = $languages->firstWhere('is_default', true)->code
            ?? DB::table('managed_languages')->where('is_default', true)->value('code');
        $locales = $languages->pluck('code')->when($defaultLocale, fn (Collection $codes) => $codes->push($defaultLocale));
        $latest = DB::table('translation_versions')->select('locale')->selectRaw('MAX(version) as version')
            ->whereIn('locale', $locales->unique())->groupBy('locale');
        $versions = DB::table('translation_versions as revisions')
            ->joinSub($latest, 'latest', function (JoinClause $join): void {
                $join->on('latest.locale', '=', 'revisions.locale')->on('latest.version', '=', 'revisions.version');
            })->get(['revisions.locale', 'revisions.entries'])->keyBy('locale');
        $baseline = $this->baseline() + $this->entries($versions->get($defaultLocale));

        return $languages->map(function (stdClass $language) use ($baseline, $versions): array {
            $available = $this->installedEntries($language->code) + $this->entries($versions->get($language->code));

            return $this->coverageFor($language, $baseline, $available);
        });
    }

    private function installedEntries(string $locale): array
    {
        $groups = [
            'validation', 'auth', 'pagination', 'passwords', 'admin_validation',
            'career_validation', 'geography', 'identity', 'jobboard_messages', 'jobboard_validation',
            'recruitment_validation', 'recruitment_offers',
        ];
        $catalog = [];
        foreach ($groups as $group) {
            $catalog[$group] = Lang::getLoader()->load($locale, $group);
        }

        return array_filter(Arr::dot($catalog), 'is_string');
    }

    private function coverageFor(stdClass $language, array $baseline, array $available): array
    {
        $missing = array_diff_key($baseline, $available);

        return [
            'code' => $language->code, 'name' => $language->name,
            'active' => (bool) $language->active, 'is_default' => (bool) $language->is_default,
            'translation_percent' => round(100 * (1 - count($missing) / max(1, count($baseline))), 1),
            'missing' => array_keys($missing),
        ];
    }
}
