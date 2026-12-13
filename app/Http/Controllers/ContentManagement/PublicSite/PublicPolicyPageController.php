<?php

namespace App\Http\Controllers\ContentManagement\PublicSite;

use App\Http\Resources\ContentManagement\PublishedPlatformContentResource;
use App\Queries\ContentManagement\PlatformContent;
use App\Services\ContentManagement\RichTextDocument;
use App\Services\Localization\ManagedLanguage;
use App\Support\PublicPage;
use Illuminate\Http\Response;

final class PublicPolicyPageController
{
    private const PRESENTATION = [
        'privacy' => ['navigation.public.privacy', 'privacyText', 'privacy', 'privacy'],
        'terms' => ['navigation.public.terms', 'termsText', 'general', 'document'],
        'cookies' => ['navigation.footer.cookieSettings', 'cookiesDescription', 'privacy', 'cookies'],
        'accessibility' => ['navigation.footer.accessibilityStatement', 'accessibilityDescription', 'accessibility', 'accessibility'],
    ];

    public function __invoke(string $policy, PlatformContent $content, ManagedLanguage $languages, PublicPage $seo): Response
    {
        $locale = app()->getLocale();
        $messages = $languages->publishedPageEntries($locale, ['navigation', 'public']);
        [$label, $fallback, $category, $icon] = self::PRESENTATION[$policy];
        $entry = $content->findPublished($policy, $locale);
        $path = route('web.public.policy', compact('policy'), absolute: false);
        $document = $entry === null ? null : json_decode($entry->body_document ?? 'null', true, flags: JSON_THROW_ON_ERROR);
        $hasDocument = is_array($document) && trim(RichTextDocument::plain($document)) !== '';
        $hasContent = $hasDocument || filled($entry?->body);
        $title = $hasContent ? $entry->title : $messages[$label];
        $body = $hasContent ? $entry->body : $messages['public.support.'.$fallback];
        $publishedHere = $hasContent && $entry->locale === $locale;
        $directory = [];
        foreach (self::PRESENTATION as $slug => [$name, , , $symbol]) {
            $directory[$slug] = ['title' => $messages[$name], 'icon' => $symbol];
        }
        $metadata = $seo->metadata($path, $title, $document['content'][0]['content'][0]['text'] ?? $body,
            indexable: $publishedHere, locales: $publishedHere ? $content->publishedLocales($policy) : []);

        return PublicPage::render([
            ...$metadata,
            'publicEntry' => 'resources/js/modules/public/pages/'.($policy === 'cookies' ? 'CookieSettingsView' : 'LegalDocumentView').'.vue',
            'publicRoute' => 'policy',
            'initialPublication' => ['slug' => $policy, 'entry' => $entry ? (new PublishedPlatformContentResource($entry))->resolve(request()) : null],
            'canonicalUrl' => $hasContent && ! $publishedHere ? $seo->localizedUrl($path, $entry->locale) : $metadata['canonicalUrl'],
            'publicContent' => [
                'title' => $title,
                'language' => $hasContent ? $entry->locale : $locale,
                'body' => $body,
                'bodyHtml' => $hasDocument ? RichTextDocument::html($document) : null,
                'policy' => [
                    'slug' => $policy,
                    'icon' => $icon,
                    'category' => $category,
                    'contact' => $messages['navigation.public.contact'],
                    'directory' => $directory,
                    'collection' => $messages['public.documents.title'],
                    'notice' => ! $hasContent && in_array($policy, ['privacy', 'terms'], true)
                        ? $messages['public.support.editorialNotice'] : null,
                ],
            ],
        ]);
    }
}
