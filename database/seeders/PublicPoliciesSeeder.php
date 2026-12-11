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

    public function run(PlatformContentRevisions $revisions): void
    {
        $initialTerms = require database_path('data/content/registration-terms.php');

        DB::transaction(function () use ($initialTerms, $revisions): void {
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
                    $upgrade = $slug === 'terms' && isset($initialTerms[$locale])
                        && $this->isInitialTerms($published, $current, $initialTerms[$locale]);
                    if (($current !== null || $published !== null) && ! $upgrade) {
                        continue;
                    }

                    $document = $this->document($slug, $intro, array_slice($policy, 2));
                    $body = RichTextDocument::plain($document);
                    $encoded = json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                    $revisions->project($slug, $locale, $title, $body, $encoded, publish: true);
                    $revisions->append(null, $slug, $locale, ($current?->version ?? 0) + 1, TranslationStatus::Published, $title, $body, $encoded);
                }
            }
        }, attempts: 5);
    }

    private function isInitialTerms(?EditorialPublication $published, ?PlatformContentRevision $current, array $original): bool
    {
        if ($current?->version !== 1 || $current->actor_id !== null || $current->status !== TranslationStatus::Published
            || [$current->title, $current->body] !== $original || $current->body_document !== null || $published === null) {
            return false;
        }

        return [$published->getAttribute('title'), $published->getAttribute('body')] === $original
            && $published->getAttribute('body_document') === null && $published->getAttribute('published_at') !== null;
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
