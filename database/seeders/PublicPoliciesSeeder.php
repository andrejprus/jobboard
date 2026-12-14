<?php

namespace Database\Seeders;

use App\Enums\TranslationManagement\TranslationStatus;
use App\Models\ContentManagement\EditorialPublication;
use App\Models\ContentManagement\PlatformContentRevision;
use App\Models\Localization\ManagedLocale;
use App\Services\ContentManagement\PlatformContentRevisions;
use App\Services\ContentManagement\RichTextDocument;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class PublicPoliciesSeeder extends Seeder
{
    // Exact document fingerprints of the previous built-in cookie notices.
    private const PREVIOUS_COOKIES = [
        'de' => '25d44cf26a26823f2c586fcf769e082d3e33820d64a65f8fb4fb4b30435fb30c',
        'en' => 'd7203208a63f3cabb32fd8b6f5953dcff5b2fb8203ad25e61f1122cd3604ff17',
        'es' => 'd930316c9b5e67f07e0583f9c5cd1103529b8d57bf4457ce25d6dd955ee0eacb',
        'et' => '969b631ae78d798795e4f4152d36888d17cfe8087efb23a5cdadab008d6c8213',
        'fr' => '5588c7ce1379e59f3f5ff7dfcc7e8d68df0a9ed52a48ea189a4bbf0886cf5e28',
        'it' => 'c0d0fddc5412ff081623f81d3942441469c76211dda74bf6ed20f8e1d315b56e',
        'lt' => 'd5c471e5f7655389aa4fcb21cc2e533588fb37d78055e87a17d65ae3e599a3a7',
        'lv' => '2cce8ef3ef4e77c8a7f93467c7fd61fc1492791855de4941e0831e7476e4db7a',
        'pl' => '8b36f481c9fd52647e5a6d5f2b826118785f7d88963f3c241e26d659450c4037',
        'pt' => '82cc83745cdc077e6bc8430b02820529695bae3ffa671ffd951d829ca1afa785',
        'ru' => 'dd52819a315f6b98722d4136b887d11e9d0db7198e14b844786a7b386dd89030',
        'uk' => 'b5ade4c6313cde435e37d4263cd206f8a3a2ddff3fdbf9e405912416fa2c009e',
    ];

    private const REFERENCES = [
        'privacy' => [
            'GDPR' => 'https://eur-lex.europa.eu/eli/reg/2016/679/oj',
            'VDAI' => 'https://vdai.lrv.lt/en/structure-and-contacts/handling-of-complaints/',
        ],
        'accessibility' => ['WCAG 2.2' => 'https://www.w3.org/TR/WCAG22/'],
    ];

    public function run(PlatformContentRevisions $revisions, bool $existingOnly = false, ?string $only = null): void
    {
        $initialTerms = require database_path('data/content/registration-terms.php');

        DB::transaction(function () use ($initialTerms, $revisions, $existingOnly, $only): void {
            $locales = ManagedLocale::query()->pluck('code')->flip();

            foreach (glob(database_path('data/content/public-policies/*.json')) ?: [] as $path) {
                $locale = basename($path, '.json');
                if (! $locales->has($locale)) {
                    continue;
                }
                $policies = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

                foreach ($policies as $slug => $policy) {
                    if ($only !== null && $only !== $slug) {
                        continue;
                    }
                    [$title, $intro] = $policy;
                    $current = $revisions->forLocale($slug, $locale)->latest('version')->first();
                    $published = EditorialPublication::query()->where(compact('slug', 'locale'))->first();
                    if ($existingOnly && $current === null && $published === null) {
                        continue;
                    }

                    $document = $this->document($slug, $intro, array_slice($policy, 2));
                    $body = RichTextDocument::plain($document);
                    $encoded = json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                    if ($current !== null || $published !== null) {
                        $initial = $initialTerms[$locale] ?? null;
                        $initialMatch = $slug === 'terms' && $initial !== null && $current?->version === 1
                            && ($this->matchesSystemCopy($published, $current, $initial[0], $initial[1], null)
                                || $this->matchesSystemCopy($published, $current, $this->legacyText($initial[0]), $this->legacyText($initial[1]), null));
                        $legacyMatch = (str_contains($title, '{appName}') || str_contains($body, '{appName}'))
                            && $this->matchesSystemCopy($published, $current,
                                $this->legacyText($title), $this->legacyText($body), $this->legacyText($encoded));
                        $previousCookies = $slug === 'cookies' && $current?->body_document !== null
                            && hash('sha256', $current->body_document) === (self::PREVIOUS_COOKIES[$locale] ?? null)
                            && $this->matchesSystemCopy($published, $current, $title,
                                RichTextDocument::plain(json_decode($current->body_document, true, flags: JSON_THROW_ON_ERROR)), $current->body_document);
                        if (! $initialMatch && ! $legacyMatch && ! $previousCookies) {
                            continue;
                        }
                    }

                    $revisions->project($slug, $locale, $title, $body, $encoded, publish: true);
                    $revisions->append(null, $slug, $locale, ($current->version ?? 0) + 1, TranslationStatus::Published, $title, $body, $encoded);
                }
            }
        }, attempts: 5);
    }

    private function matchesSystemCopy(?EditorialPublication $published, ?PlatformContentRevision $current, string $title, string $body, ?string $document): bool
    {
        if ($current === null || $current->actor_id !== null || $current->status !== TranslationStatus::Published
            || $published === null || $published->published_at === null) {
            return false;
        }
        $copy = [$title, $body, $document];

        return [$current->title, $current->body, $current->body_document] === $copy
            && [$published->getAttribute('title'), $published->getAttribute('body')] === [$title, $body]
            && $this->orderedDocument($published->body_document) === $this->orderedDocument(
                $document === null ? null : json_decode($document, true, flags: JSON_THROW_ON_ERROR)
            );
    }

    // JSON columns can reorder object keys. List order and scalar types are editorial content.
    private function orderedDocument(?array $document): ?array
    {
        if ($document === null) {
            return null;
        }
        if (! array_is_list($document)) {
            ksort($document);
        }
        foreach ($document as $key => $value) {
            if (is_array($value)) {
                $document[$key] = $this->orderedDocument($value);
            }
        }

        return $document;
    }

    private function legacyText(string $template): string
    {
        // Match only the exact text that earlier releases installed, including Estonian inflections.
        return strtr($template, ['Portaali {appName}' => 'JobBoardi', 'portaali {appName}' => 'JobBoardi', '{appName}' => 'JobBoard']);
    }

    private function document(string $slug, string $intro, array $sections): array
    {
        $text = static fn (string $value): array => ['type' => 'text', 'text' => $value];
        $paragraph = static fn (string $value): array => ['type' => 'paragraph', 'content' => [$text($value)]];
        $content = [$paragraph($intro)];

        foreach ($sections as [$heading, $body]) {
            $content[] = ['type' => 'heading', 'attrs' => ['level' => 2], 'content' => [$text($heading)]];
            $content[] = $paragraph($body);
        }

        foreach (self::REFERENCES[$slug] ?? [] as $label => $address) {
            $link = [...$text($label), 'marks' => [['type' => 'link', 'attrs' => ['href' => $address]]]];
            $content[] = ['type' => 'paragraph', 'content' => [$link]];
        }

        return RichTextDocument::document(['type' => 'doc', 'content' => $content], 'body_document', 20_000);
    }
}
