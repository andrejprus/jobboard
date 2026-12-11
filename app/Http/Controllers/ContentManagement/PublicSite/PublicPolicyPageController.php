<?php

namespace App\Http\Controllers\ContentManagement\PublicSite;

use App\Queries\ContentManagement\PlatformContent;
use App\Services\ContentManagement\RichTextDocument;
use App\Services\Localization\ManagedLanguage;
use App\Support\PublicPage;
use Illuminate\Http\Response;

final class PublicPolicyPageController
{
    private const PRESENTATION = [
        'privacy' => ['navigation.public.privacy', 'privacyText', 'privacy'],
        'terms' => ['navigation.public.terms', 'termsText', 'general'],
        'cookies' => ['navigation.footer.cookieSettings', 'cookiesDescription', 'privacy'],
        'accessibility' => ['navigation.footer.accessibilityStatement', 'accessibilityDescription', 'accessibility'],
    ];

    public function __invoke(string $policy, PlatformContent $content, ManagedLanguage $languages, PublicPage $seo): Response
    {
        $locale = app()->getLocale();
        $messages = (array) $languages->publishedVersion($locale, ['navigation', 'public'])['entries'];
        [$label, $fallback, $category] = self::PRESENTATION[$policy];
        $entry = $content->findPublished($policy, $locale);
        $path = route('web.public.policy', compact('policy'), absolute: false);
        $title = $entry->title ?? $messages[$label];
        $body = $entry->body ?? $messages['public.support.'.$fallback];
        $document = $entry === null ? null : json_decode($entry->body_document ?? 'null', true, flags: JSON_THROW_ON_ERROR);
        $publishedHere = $entry?->locale === $locale;
        $metadata = $seo->metadata($path, $title, $document['content'][0]['content'][0]['text'] ?? $body,
            indexable: $publishedHere, locales: $publishedHere ? $content->publishedLocales($policy) : []);

        return PublicPage::render([
            ...$metadata,
            'canonicalUrl' => $entry !== null && ! $publishedHere ? $seo->localizedUrl($path, $entry->locale) : $metadata['canonicalUrl'],
            'publicContent' => [
                'title' => $title,
                'language' => $entry?->locale,
                'body' => $body,
                'bodyHtml' => is_array($document) ? RichTextDocument::html($document) : null,
                'links' => [['title' => $messages['navigation.public.contact'], 'path' => route('web.public.contact', ['category' => $category], absolute: false)]],
            ],
        ]);
    }
}
