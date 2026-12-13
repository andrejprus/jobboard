<?php

namespace App\Http\Controllers\ContentManagement\PublicSite;

use App\Http\Resources\ContentManagement\PublishedPlatformContentResource;
use App\Services\ContentManagement\FaqPage;
use App\Services\Localization\ManagedLanguage;
use App\Support\PublicPage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class InformationPageController
{
    public function __invoke(Request $request, ManagedLanguage $languages, PublicPage $seo): Response
    {
        $type = $request->routeIs('web.public.about') ? 'about' : 'contact';
        $locale = app()->getLocale();
        $messages = $languages->publishedPageEntries($locale, ['navigation', 'public', 'home']);
        $title = $messages["navigation.public.$type"];
        $description = $messages[$type === 'about' ? 'public.about.intro' : 'public.contact.description'];
        $body = $type === 'about' ? $messages['public.about.body'] : null;
        $sections = $type === 'about' ? [
            ['label' => $messages['home.candidateTitle'], 'items' => [$messages['public.about.candidate']]],
            ['label' => $messages['home.employerTitle'], 'items' => [$messages['public.about.employer']]],
            ['label' => $messages['public.about.decisionsTitle'], 'items' => [$messages['public.about.decisions']]],
            ['label' => $messages['public.about.supportTitle'], 'items' => []],
        ] : [];

        return PublicPage::render([
            ...$seo->metadata(route('web.public.'.$type, absolute: false), $title, $description, type: $type),
            'publicEntry' => $type === 'about'
                ? 'resources/js/modules/public/pages/AboutView.vue'
                : 'resources/js/modules/public/pages/ContactView.vue',
            'publicContent' => ['title' => $title, 'intro' => $description, 'path' => $type, 'body' => $body, 'sections' => $sections, $type => $messages],
        ]);
    }

    public function mobileApp(ManagedLanguage $languages, PublicPage $seo): Response
    {
        $messages = $languages->publishedPageEntries(app()->getLocale(), ['public', 'jobs']);
        $title = $messages['public.app.title'];
        $description = $messages['public.app.subtitle'];
        $sections = [['label' => $messages['public.app.featuresTitle'], 'items' => [$messages['public.app.featuresIntro']]]];
        foreach (['jobs', 'companies', 'candidate', 'employer'] as $feature) {
            $sections[] = ['label' => $messages["public.app.features.{$feature}Title"], 'items' => [$messages["public.app.features.{$feature}Text"]]];
        }
        $sections[] = ['label' => $messages['public.app.installTitle'], 'items' => [$messages['public.app.installText']]];
        $sections[] = ['label' => $messages['public.app.features.languageTitle'], 'items' => [$messages['public.app.features.languageText']]];
        $sections[] = ['label' => $messages['public.app.refreshTitle'], 'items' => [$messages['public.app.refreshText']]];

        return PublicPage::render([
            ...$seo->metadata(route('web.public.mobile-app', absolute: false), $title, $description, indexable: false),
            'publicEntry' => 'resources/js/modules/public/pages/AppDownloadView.vue',
            'publicContent' => [
                'title' => $title,
                'intro' => $description,
                'body' => implode("\n", [$messages['public.app.androidVersion'], $messages['public.app.features.europeText'], $messages['public.app.liveUpdates']]),
                'android' => ['europe' => $messages['jobs.europe.title'], 'browse' => $messages['public.app.browseJobs'], 'format' => $messages['public.app.releaseFormat'], 'digest' => $messages['public.app.digest'], 'download' => $messages['public.app.download'], 'pending' => $messages['public.app.comingSoon']],
                'sections' => $sections,
            ],
        ]);
    }

    public function faq(FaqPage $faq, PublicPage $seo): Response
    {
        $content = $faq->content(app()->getLocale());
        $entry = $content['publication'];
        unset($content['publication']);

        return PublicPage::render([
            ...$seo->metadata(route('web.public.faq', absolute: false), $content['title'], $content['intro'], $content['bodyHtml'] !== '' || $content['faqGroups'] !== []),
            'publicEntry' => 'resources/js/modules/public/pages/FaqView.vue',
            'publicRoute' => 'faq',
            'initialPublication' => ['slug' => 'faq', 'entry' => $entry ? (new PublishedPlatformContentResource($entry))->resolve(request()) : null],
            'publicContent' => $content,
        ]);
    }
}
