<?php

namespace Tests\Feature\Content;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ResumeRichTextTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/candidate/resumes';

    public function test_formatted_content_keeps_plain_api_values_and_renders_in_preview_and_pdf(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->seeker());

        $summary = [
            'type' => 'doc',
            'content' => [[
                'type' => 'paragraph',
                'content' => [
                    ['type' => 'text', 'text' => 'Built', 'marks' => [['type' => 'bold']]],
                    ['type' => 'text', 'text' => ' reliable <systems>.'],
                ],
            ]],
        ];
        $experience = [
            'type' => 'doc',
            'content' => [[
                'type' => 'bulletList',
                'content' => [[
                    'type' => 'listItem',
                    'content' => [[
                        'type' => 'paragraph',
                        'content' => [[
                            'type' => 'text',
                            'text' => 'Portfolio',
                            'marks' => [['type' => 'link', 'attrs' => ['href' => 'https://portfolio.example.test/']]],
                        ]],
                    ]],
                ]],
            ]],
        ];

        $resume = $this->postJson(self::API, [
            'title' => 'Developer',
            'language' => 'en',
            'template' => 'classic',
            'content' => [
                'name' => 'Anna',
                'headline' => '<Lead>',
                'contacts' => 'anna@example.test',
                'summary' => 'Old compatibility value',
                'formatted' => ['summary' => $summary, 'experience' => $experience],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.versions.0.content.summary', 'Built reliable <systems>.')
            ->assertJsonPath('data.versions.0.content.experience', 'Portfolio')
            ->assertJsonPath('data.versions.0.content.formatted.summary', $summary)
            ->json('data');

        $version = $resume['versions'][0];
        $preview = $this->get($version['preview_url'])->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')->streamedContent();
        $this->assertStringContainsString('<strong>Built</strong> reliable &lt;systems&gt;.', $preview);
        $this->assertStringContainsString('<ul><li>', $preview);
        $this->assertStringContainsString('href="https://portfolio.example.test/"', $preview);
        $this->assertStringContainsString('&lt;Lead&gt;', $preview);
        $this->assertStringContainsString('anna@example.test', $preview);
        $this->assertStringNotContainsString('Old compatibility value', $preview);

        $pdf = $this->get($version['pdf_url'])->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringContainsString('/URI (https://portfolio.example.test/)', $pdf);

        $this->getJson(self::API)->assertOk()
            ->assertJsonPath('data.0.versions.0.content.formatted.experience.content.0.type', 'bulletList');
    }

    public function test_legacy_plain_versions_and_subsequent_rich_versions_are_supported(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->seeker());

        $resume = $this->postJson(self::API, [
            'title' => 'Plain resume',
            'language' => 'en',
            'template' => 'classic',
            'content' => ['name' => 'Anna', 'summary' => "One\n<em>Two</em>"],
        ])->assertCreated()
            ->assertJsonMissingPath('data.versions.0.content.formatted')
            ->assertJsonPath('data.versions.0.content.summary', "One\n<em>Two</em>")
            ->json('data');

        $previewUrl = $resume['versions'][0]['preview_url'];
        $legacy = $this->get($previewUrl)->assertOk()->streamedContent();
        $this->assertStringContainsString("One\n&lt;em&gt;Two&lt;/em&gt;", $legacy);

        $this->postJson(self::API.'/'.$resume['id'].'/versions', [
            'template' => 'modern',
            'content' => [
                'name' => 'Anna',
                'summary' => 'Cached plain value',
                'formatted' => [
                    'summary' => ['type' => 'doc', 'content' => [['type' => 'paragraph']]],
                    'education' => self::document('University'),
                    'skills' => self::document('PHP'),
                ],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.versions.0.content.summary', '')
            ->assertJsonPath('data.versions.0.content.education', 'University')
            ->assertJsonPath('data.versions.0.content.skills', 'PHP')
            ->assertJsonMissingPath('data.versions.1.content.formatted')
            ->assertJsonPath('data.versions.1.preview_url', $previewUrl);

        $this->assertSame($legacy, $this->get($previewUrl)->assertOk()->streamedContent());
    }

    public function test_invalid_or_overlong_documents_are_rejected_before_writing_files(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->seeker());

        $metadata = ['title' => 'Developer', 'language' => 'en', 'template' => 'compact'];
        $unsafeLink = self::document('Portfolio');
        $unsafeLink['content'][0]['content'][0]['marks'] = [
            ['type' => 'link', 'attrs' => ['href' => 'ftp://example.test/']],
        ];

        foreach ([
            [['summary' => $unsafeLink], 'content.formatted.summary'],
            [['summary' => self::document(str_repeat('x', 4001))], 'content.formatted.summary'],
            [['summary' => 'unsupported structure'], 'content.formatted.summary'],
            [['contacts' => self::document('Unexpected rich contact field')], 'content.formatted'],
        ] as [$formatted, $field]) {
            $this->postJson(self::API, [...$metadata, 'content' => ['name' => 'Anna', 'formatted' => $formatted]])
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }

        Storage::disk('local')->assertDirectoryEmpty('resumes');
    }

    private static function document(string $plain): array
    {
        return [
            'type' => 'doc',
            'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $plain]]]],
        ];
    }
}
