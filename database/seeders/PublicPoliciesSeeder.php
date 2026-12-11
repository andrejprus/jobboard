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
    private const REFERENCES = [
        'privacy' => [
            'GDPR' => 'https://eur-lex.europa.eu/eli/reg/2016/679/oj',
            'VDAI' => 'https://vdai.lrv.lt/en/structure-and-contacts/handling-of-complaints/',
        ],
        'accessibility' => ['WCAG 2.2' => 'https://www.w3.org/TR/WCAG22/'],
    ];

    public function run(PlatformContentRevisions $revisions, bool $existingOnly = false): void
    {
        $initialTerms = require database_path('data/content/registration-terms.php');

        DB::transaction(function () use ($initialTerms, $revisions, $existingOnly): void {
            $locales = ManagedLocale::query()->pluck('code')->flip();

            foreach (glob(database_path('data/content/public-policies/*.json')) ?: [] as $path) {
                $locale = basename($path, '.json');
                if (! $locales->has($locale)) {
                    continue;
                }
                $policies = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

                foreach ($policies as $slug => $policy) {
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
                        if (! $initialMatch && ! $legacyMatch) {
                            continue;
                        }
                    }

                    $revisions->project($slug, $locale, $title, $body, $encoded, publish: true);
                    $revisions->append(null, $slug, $locale, ($current?->version ?? 0) + 1, TranslationStatus::Published, $title, $body, $encoded);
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
            && [$published->getAttribute('title'), $published->getAttribute('body'), $published->getRawOriginal('body_document')] === $copy;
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
