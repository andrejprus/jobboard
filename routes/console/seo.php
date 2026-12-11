<?php

use App\Actions\Seo\SuggestPublicLandings;
use App\Services\Localization\ManagedLanguage;
use App\Services\Seo\SeoAuditService;
use App\Services\Seo\SitemapService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;

$checks = [
    'audit' => [],
    'check' => [],
    'metadata' => ['missing_title', 'missing_description', 'duplicate_metadata', 'open_graph'],
    'structured-data' => ['structured_data', 'job_posting'],
    'job-postings' => ['job_posting'],
    'expired-jobs' => ['expired_job'],
    'canonicals' => ['canonical'],
    'hreflang' => ['hreflang'],
    'broken-links' => ['broken_link'],
    'redirects' => ['redirect'],
    'coverage' => ['missing_title', 'missing_description', 'canonical', 'html', 'hreflang', 'open_graph', 'alt', 'empty_landing'],
    'report' => [],
];

foreach ($checks as $operation => $checkNames) {
    Artisan::command("seo:{$operation} {--limit=100} {--json} {--store}", function (SeoAuditService $audit) use ($operation, $checkNames): int {
        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
        if ($limit === false) {
            $this->error('Choose a page limit between 1 and 1000.');

            return 2;
        }
        $result = $audit->audit($limit, $operation === 'audit' && (bool) $this->option('store'));
        if ($checkNames !== []) {
            $result['findings'] = array_values(array_filter($result['findings'], static fn (array $issue): bool => in_array($issue['check'], $checkNames, true)));
        }
        $this->line(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR | ($this->option('json') ? 0 : JSON_PRETTY_PRINT)));

        return $result['findings'] === [] || $operation === 'report' ? 0 : 1;
    })->purpose('Inspect current public SEO data and initial HTML using the Laravel web routes');
}

Artisan::command('seo:translations {--json}', function (ManagedLanguage $languages): int {
    $catalogue = static function (string $locale): array {
        $catalogues = [];
        foreach (['seo', 'seo_admin'] as $group) {
            $file = lang_path("{$locale}/{$group}.php");
            $catalogues[$group] = is_file($file) ? require $file : [];
        }

        return Arr::dot($catalogues);
    };
    $base = $catalogue('en');
    $keys = array_keys($base);
    $missing = [];
    $count = 0;
    $locales = $languages->activeLanguages()->pluck('code')->all();
    foreach ($locales as $locale) {
        $translated = $catalogue($locale);
        foreach ($keys as $key) {
            preg_match_all('/\{[a-z_]+\}|:[a-z_]+/i', $base[$key], $expected);
            preg_match_all('/\{[a-z_]+\}|:[a-z_]+/i', (string) ($translated[$key] ?? ''), $actual);
            if (! filled($translated[$key] ?? null) || array_diff($expected[0], $actual[0]) || array_diff($actual[0], $expected[0])) {
                $missing[] = $locale.'.'.$key;
            } else {
                $count++;
            }
        }
    }

    $total = count($keys) * count($locales);
    $this->line(json_encode([
        'locales' => $locales, 'translated' => $count, 'total' => $total,
        'coverage_percent' => $total === 0 ? null : round(100 * $count / $total, 2), 'missing' => $missing,
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR | ($this->option('json') ? 0 : JSON_PRETTY_PRINT)));

    return $missing === [] && $total > 0 ? 0 : 1;
})->purpose('Check the shipped SEO vocabulary for each active locale');

Artisan::command('seo:sitemap:generate', function (SitemapService $sitemap): int {
    $this->line(view('seo.sitemap-index', ['urls' => $sitemap->index()])->render());

    return 0;
})->purpose('Generate the current XML sitemap index on stdout');

Artisan::command('seo:sitemap:validate', function (SeoAuditService $audit): int {
    [$maps, $urls, $findings] = $audit->sitemaps();
    $this->line(json_encode(['sitemaps' => count($maps), 'urls' => count($urls), 'findings' => $findings], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

    return $findings === [] ? 0 : 1;
})->purpose('Validate sitemap HTTP and XML contracts, size bounds and duplicate URLs');

Artisan::command('seo:landing-pages:sync {--dry-run}', function (SuggestPublicLandings $suggestions): int {
    $this->line(json_encode($suggestions->handle((bool) $this->option('dry-run')), JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

    return 0;
})->purpose('Find useful job search combinations and add unpublished editorial drafts');

Artisan::command('seo:landing-pages:check', function (SuggestPublicLandings $suggestions): int {
    $empty = $suggestions->emptyPublished();
    $this->line(json_encode(['empty_published' => $empty], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

    return $empty === [] ? 0 : 1;
})->purpose('Find published job search landing pages without matching public vacancies');
