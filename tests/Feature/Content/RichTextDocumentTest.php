<?php

namespace Tests\Feature\Content;

use App\Services\ContentManagement\RichTextDocument;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class RichTextDocumentTest extends TestCase
{
    public function test_text_fields_keep_a_plain_projection_beside_the_document(): void
    {
        $document = RichTextDocument::fromPlainText('Preparation');
        $document['content'][0]['content'][0]['marks'] = [['type' => 'bold']];

        $this->assertSame([
            'instructions_document' => $document, 'instructions' => 'Preparation',
        ], RichTextDocument::withPlainFields(['instructions_document' => $document], ['instructions' => 80]));
        $this->assertSame([
            'instructions' => 'Legacy value', 'instructions_document' => null,
        ], RichTextDocument::withPlainFields(['instructions' => 'Legacy value'], ['instructions' => 80]));
        $this->assertSame([
            'instructions_document' => null, 'instructions' => null,
        ], RichTextDocument::withPlainFields(['instructions_document' => RichTextDocument::fromPlainText(" \u{00a0}")], ['instructions' => 80]));
        $this->assertSame(['status' => 'done'], RichTextDocument::withPlainFields(['status' => 'done'], ['instructions' => 80]));

        try {
            RichTextDocument::withPlainFields(['instructions_document' => $document], ['instructions' => 1], 'data.');
            $this->fail('An oversized document was accepted.');
        } catch (ValidationException $exception) {
            $this->assertSame(['data.instructions_document'], array_keys($exception->errors()));
        }
    }

    public function test_document_keeps_inline_spacing_and_escapes_text_in_html(): void
    {
        $raw = ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [
            ['type' => 'text', 'text' => 'Build', 'marks' => [['type' => 'bold']]],
            ['type' => 'text', 'text' => ' <reliable> products at '],
            ['type' => 'text', 'text' => 'our site', 'marks' => [['type' => 'link', 'attrs' => [
                'href' => 'https://example.test/work?team=design&mode=hybrid',
                'class' => 'user-defined-class',
            ]]]],
        ]]]];
        $document = RichTextDocument::document($raw, 'content');
        $this->assertSame('Build <reliable> products at our site', RichTextDocument::plain($document));
        $html = RichTextDocument::html($document);
        $this->assertStringContainsString('<strong>Build</strong> &lt;reliable&gt; products at', $html);
        $this->assertStringContainsString('team=design&amp;mode=hybrid" target="_blank" rel="noopener noreferrer"', $html);
        $this->assertStringNotContainsString('user-defined-class', $html);
    }

    public function test_rejects_non_web_links_and_invalid_document_shapes_at_the_field(): void
    {
        $invalid = [
            '<p>HTML</p>',
            ['type' => 'doc', 'content' => [['type' => 'image']]],
            ['type' => 'doc', 'content' => [['type' => 'bulletList']]],
            ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [
                ['type' => 'text', 'text' => 'link', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'ftp://example.test']]]],
            ]]]],
            ['type' => 'doc', 'content' => [['type' => 'paragraph', 'content' => [
                ['type' => 'text', 'text' => 'link', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'https://reader@example.test']]]],
            ]]]],
        ];
        foreach ($invalid as $source) {
            try {
                RichTextDocument::document($source, 'content.summary');
                $this->fail('Invalid editor content was accepted.');
            } catch (ValidationException $exception) {
                $this->assertSame(['content.summary'], array_keys($exception->errors()));
            }
        }
    }

    public function test_enforces_budget_on_total_text_and_keeps_plain_paragraphs(): void
    {
        $plain = "Use <angle brackets>\n\nNext paragraph";
        $document = RichTextDocument::fromPlainText($plain);
        $this->assertSame($plain, RichTextDocument::plain($document));
        $this->assertSame($document, RichTextDocument::document($document, 'body', mb_strlen($plain)));

        $this->expectException(ValidationException::class);
        RichTextDocument::document($document, 'body', mb_strlen($plain) - 1);
    }
}
