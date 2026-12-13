<?php

namespace App\Services\Seo;

use App\Enums\Jobs\JobDiscoveryKind;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Queries\ContentManagement\PublicEditorial;
use App\Queries\Jobs\PublicJobDiscovery;
use App\Queries\Seo\ReferenceSeoCatalog;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class PublicSeoPaths
{
    public const PAGES = ['/', '/jobs', '/jobs-in-europe', '/companies', '/about', '/contact', '/faq', '/job-categories', '/job-locations'];

    public function __construct(
        private PublicJobDiscovery $discovery,
        private SeoConfiguration $configuration,
        private PublicEditorial $editorial,
        private ReferenceSeoCatalog $referenceCatalog,
    ) {}

    public static function supports(string $path): bool
    {
        return in_array($path, self::PAGES, true) || self::detail($path) !== null || self::discovery($path) !== null
            || self::editorial($path) !== null || self::reference($path) !== null;
    }

    public function targetExists(string $path, ?string $locale = null): bool
    {
        if (in_array($path, self::PAGES, true)) {
            return true;
        }
        $detail = self::detail($path);
        if ($detail !== null) {
            [$group, $slug] = $detail;

            return match ($group) {
                'jobs' => JobListing::query()->publiclyVisible()->where('slug', $slug)->exists(),
                'companies' => Company::query()->where('slug', $slug)->exists(),
                'landing' => $this->configuration->publishedLanding($slug, $locale ?? app()->getLocale()) !== null,
            };
        }
        $article = self::editorial($path);
        if ($article !== null) {
            [$collection, $slug] = $article;

            return $this->editorial->published($collection)->where('locale', $locale ?? app()->getLocale())
                ->when($slug !== null, fn ($query) => $query->where('slug', $collection.'-'.$slug))->exists();
        }
        $reference = self::reference($path);
        if ($reference !== null) {
            return $reference[0] === 'skills' ? $this->referenceCatalog->skill($reference[1]) !== null
                : $this->referenceCatalog->position($reference[1]) !== null;
        }
        $node = self::discovery($path);
        if ($node === null) {
            return false;
        }
        try {
            $this->discovery->context($node[0], $node[1]);

            return true;
        } catch (NotFoundHttpException) {
            return false;
        }
    }

    /** @return array{'jobs'|'companies'|'landing', string}|null */
    private static function detail(string $path): ?array
    {
        if ($path === '/jobs/create' || preg_match('~\A/(jobs|companies|landing)/([a-z0-9][a-z0-9-]*)\z~D', $path, $parts) !== 1) {
            return null;
        }

        return [$parts[1], $parts[2]];
    }

    private static function discovery(string $path): ?array
    {
        if (preg_match('~\A/job-(categories|locations)/([a-z]+)/([1-9][0-9]{0,17})\z~D', $path, $parts) !== 1) {
            return null;
        }
        $kind = JobDiscoveryKind::tryFrom($parts[2]);

        return $kind !== null && $kind->belongsToGeography() === ($parts[1] === 'locations') ? [$kind, (int) $parts[3]] : null;
    }

    private static function editorial(string $path): ?array
    {
        if (preg_match('~\A/(blog|career-advice)(?:/([a-z0-9]+(?:-[a-z0-9]+)*))?\z~D', $path, $parts) !== 1) {
            return null;
        }

        return [$parts[1], $parts[2] ?? null];
    }

    private static function reference(string $path): ?array
    {
        return preg_match('~\A/job-categories/(skills|positions)/([1-9][0-9]{0,17})\z~D', $path, $parts) === 1
            ? [$parts[1], (int) $parts[2]]
            : null;
    }
}
