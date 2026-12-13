<?php

namespace App\Services\Jobs;

use App\Services\Localization\ManagedLanguage;
use App\Support\PublicPage;
use Illuminate\Support\Facades\File;

final readonly class EuropeanJobsPage
{
    public function __construct(private ManagedLanguage $languages) {}

    /** @return array{title: string, intro: string, europe: array<string, list<array<string, mixed>>>} */
    public function content(string $locale): array
    {
        $labels = $this->languages->publishedPageEntries($locale, ['jobs']);
        $countries = File::json(resource_path('js/modules/jobs/content/europe.json'), JSON_THROW_ON_ERROR);
        $groups = ['jobs.europe.local' => [], 'jobs.europe.external' => []];
        foreach ($countries as $country) {
            $group = $country['sites'] === [] ? 'jobs.europe.local' : 'jobs.europe.external';
            $groups[$group][] = [...$country, 'flag' => PublicPage::countryFlag($country['code'])];
        }

        return ['title' => $labels['jobs.europe.title'], 'intro' => $labels['jobs.europe.intro'], 'europe' => $groups];
    }
}
