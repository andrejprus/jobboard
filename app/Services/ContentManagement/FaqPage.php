<?php

namespace App\Services\ContentManagement;

use App\Queries\ContentManagement\PlatformContent;
use App\Services\Localization\ManagedLanguage;

final readonly class FaqPage
{
    public function __construct(private ManagedLanguage $languages, private PlatformContent $publications) {}

    /** @return array{publication: ?\stdClass, title: string, intro: string, bodyHtml: string, faqGroups: list<array{title: string, questions: list<array{question: string, answer: string}>}>} */
    public function content(string $locale): array
    {
        $messages = $this->languages->publishedPageEntries($locale, ['auth', 'faq', 'home', 'navigation', 'public']);
        $entry = $this->publications->findPublished('faq', $locale);
        $intro = $messages['public.faq.description'];
        if ($entry !== null && $entry->locale === $locale) {
            $document = json_decode($entry->body_document ?? 'null', true);

            return [
                'publication' => $entry,
                'title' => $entry->title,
                'intro' => $intro,
                'bodyHtml' => RichTextDocument::articleHtml(is_array($document) ? $document : null, $entry->body),
                'faqGroups' => [],
            ];
        }

        $groups = [];
        $topics = json_decode(file_get_contents(resource_path('js/modules/public/content/faq-topics.json')), true, flags: JSON_THROW_ON_ERROR);
        foreach ($topics as $category => $items) {
            $questions = [];
            foreach ($items as $topic) {
                [$question, $answer] = match (true) {
                    str_starts_with($topic, 'home.faq.') => [$topic.'Title', $topic.'Text'],
                    str_starts_with($topic, 'auth.registration.') => [$topic.'Question', $topic.'Answer'],
                    default => ["faq.entries.$topic.question", "faq.entries.$topic.answer"],
                };
                $questions[] = ['question' => $messages[$question], 'answer' => $messages[$answer]];
            }
            $groups[] = ['title' => $messages["faq.categories.$category"], 'questions' => $questions];
        }

        return ['publication' => null, 'title' => $messages['navigation.footer.help'], 'intro' => $intro, 'bodyHtml' => '', 'faqGroups' => $groups];
    }
}
