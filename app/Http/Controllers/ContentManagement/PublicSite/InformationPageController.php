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
        $messages = (array) $languages->publishedVersion($locale, ['navigation', 'public'])['entries'];
        $title = $messages["navigation.public.$type"];
        $description = $messages[$type === 'about' ? 'public.about.intro' : 'public.contact.description'];
        $body = $type === 'about' ? $messages['public.about.body'] : null;

        return PublicPage::render([
            ...$seo->metadata(route('web.public.'.$type, absolute: false), $title, $description, type: $type),
            'publicEntry' => $type === 'about'
                ? 'resources/js/modules/public/pages/AboutView.vue'
                : 'resources/js/modules/public/pages/ContactView.vue',
            'publicContent' => ['title' => $title, 'intro' => $description, 'body' => $body],
        ]);
    }

    public function faq(ManagedLanguage $languages, PlatformContent $platformContent, PublicPage $seo): Response
    {
        $locale = app()->getLocale();
        $messages = (array) $languages->publishedVersion($locale, ['faq', 'home', 'navigation', 'public'])['entries'];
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
