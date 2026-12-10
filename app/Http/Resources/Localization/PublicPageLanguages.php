<?php

namespace App\Http\Resources\Localization;

use App\Services\Localization\ManagedLanguage;
use Illuminate\View\View;

final readonly class PublicPageLanguages
{
    public function __construct(private ManagedLanguage $languages) {}

    public function compose(View $view): void
    {
        $route = $view->getData()['publicRoute'] ?? null;
        if ($route === null || auth()->check()) {
            return;
        }

        $available = $this->languages->activeLanguages();
        $locale = app()->getLocale();
        if ($available->count() > 50 || ! $available->contains('code', $locale)) {
            return;
        }
        $available = $available->sortBy([['is_default', 'desc'], ['sort_order', 'asc'], ['code', 'asc']])->values();

        $groups = json_decode(file_get_contents(resource_path('js/localization/publicRouteGroups.json')), true, flags: JSON_THROW_ON_ERROR);
        $translations = $this->languages->publishedVersion($locale, [...$groups['common'], ...$groups[$route]]);
        $view->with('publicLanguages', [
            'languages' => PublicLanguageResource::collection($available)->resolve(),
            'translations' => (new PublicTranslationsResource($translations))->resolve(),
        ]);
    }
}
