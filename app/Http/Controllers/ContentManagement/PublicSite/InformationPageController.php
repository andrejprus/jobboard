<?php

namespace App\Http\Controllers\ContentManagement\PublicSite;

use App\Queries\ContentManagement\PlatformContent;
use App\Services\ContentManagement\RichTextDocument;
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
            'publicContent' => ['title' => $title, 'intro' => $description, 'body' => $body, 'sections' => $sections, 'about' => $type === 'about' ? $messages : null],
        ]);
    }

    public function mobileApp(ManagedLanguage $languages, PublicPage $seo): Response
    {
        $messages = $languages->publishedPageEntries(app()->getLocale(), ['public']);
        $title = $messages['public.app.title'];
        $description = $messages['public.app.subtitle'];
        $sections = [];
        foreach (['jobs', 'companies', 'candidate', 'employer', 'language'] as $feature) {
            $sections[] = ['label' => $messages["public.app.features.{$feature}Title"], 'items' => [$messages["public.app.features.{$feature}Text"]]];
        }
        $sections[] = ['label' => $messages['public.app.refreshTitle'], 'items' => [$messages['public.app.refreshText']]];

        return PublicPage::render([
            ...$seo->metadata(route('web.public.mobile-app', absolute: false), $title, $description, indexable: false),
            'publicEntry' => 'resources/js/modules/public/pages/AppDownloadView.vue',
            'publicContent' => [
                'title' => $title,
                'intro' => $description,
                'body' => implode("\n", [$messages['public.app.liveUpdates'], $messages['public.app.androidVersion']]),
                'android' => ['format' => $messages['public.app.releaseFormat'], 'digest' => $messages['public.app.digest'], 'download' => $messages['public.app.download'], 'pending' => $messages['public.app.comingSoon']],
                'sections' => $sections,
            ],
        ]);
    }

    public function faq(ManagedLanguage $languages, PlatformContent $platformContent, PublicPage $seo): Response
    {
        $locale = app()->getLocale();
        $messages = $languages->publishedPageEntries($locale, ['faq', 'home', 'navigation', 'public']);
        $entry = $platformContent->findPublished('faq', $locale);
        $description = $messages['public.faq.description'];
        $title = $messages['navigation.footer.help'];
        $body = '';
        $document = $entry === null ? null : json_decode($entry->body_document ?? 'null', true);
        $questions = [];
        if ($entry !== null && $entry->locale === $locale) {
            $title = $entry->title;
            $body = is_array($document) ? RichTextDocument::html($document) : '<p>'.nl2br(e($entry->body), false).'</p>';
        } else {
            $topics = json_decode(file_get_contents(resource_path('js/modules/public/content/faq-topics.json')), true, flags: JSON_THROW_ON_ERROR);
            foreach ($topics as $topic) {
                $fromHome = str_starts_with($topic, 'home.faq.');
                $questionKey = $fromHome ? $topic.'Title' : 'faq.entries.'.$topic.'.question';
                $answerKey = $fromHome ? $topic.'Text' : 'faq.entries.'.$topic.'.answer';
                if (isset($messages[$questionKey], $messages[$answerKey])) {
                    $questions[] = ['label' => $messages[$questionKey], 'items' => [$messages[$answerKey]]];
                }
            }
        }

        return PublicPage::render([
            ...$seo->metadata(route('web.public.faq', absolute: false), $title, $description, $body !== '' || $questions !== []),
            'publicEntry' => 'resources/js/modules/public/pages/FaqView.vue',
            'publicContent' => ['title' => $title, 'intro' => $description, 'bodyHtml' => $body, 'sections' => $questions],
        ]);
    }
}
