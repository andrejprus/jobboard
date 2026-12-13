<?php

namespace Tests\Feature\Content;

use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class VueViewsTest extends TestCase
{
    use RefreshDatabase;

    public function test_support_pages_offer_localized_working_links_before_javascript(): void
    {
        $this->withoutVite();
        foreach (['contact', 'report-content', 'help'] as $path) {
            $html = $this->get('/'.$path.'?lang=lt')->assertOk()->getContent();
            $document = HTMLDocument::createFromString($html, LIBXML_NOERROR, 'UTF-8');
            $this->assertSame(1, $document->querySelectorAll('main h1')->length);
            foreach (['faq', 'accessibility', 'cookies', 'terms', 'privacy', 'help', 'contact', 'report-content'] as $destination) {
                if ($destination === $path) {
                    continue;
                }
                $link = $document->querySelector('main a[href="/'.$destination.'?lang=lt"]');
                $this->assertNotNull($link?->querySelector('svg > *'), $path.' -> '.$destination);
                $this->assertNotEmpty(trim($link->textContent));
            }
        }
    }

    public function test_view_props_and_json_are_escaped_and_undeclared_attributes_never_leak(): void
    {
        $text = '</script><img src=x onerror="alert(1)"> & č';
        $markup = view('components.public.paragraph', ['text' => $text."\nNext"])->render();
        $this->assertStringContainsString(e($text)."<br>\nNext", $markup);
        $this->assertStringNotContainsString('<img', $markup);

        $config = view('components.app.client-config', [
            'publicLanguages' => ['sample' => $text],
            'secret' => 'private-test-field',
        ])->render();
        $this->assertStringNotContainsString('private-test-field', $config);
        $this->assertStringNotContainsString('<img', $config);
        $element = HTMLDocument::createFromString($config, LIBXML_NOERROR, 'UTF-8')->querySelector('#public-languages');
        $this->assertSame(['sample' => $text], json_decode($element->textContent, true, flags: JSON_THROW_ON_ERROR));

        $icon = view('components.lucide-icon', ['name' => 'login', 'size' => 24, 'onclick' => 'private-test-field'])->render();
        $this->assertStringContainsString('width="24"', $icon);
        $this->assertStringNotContainsString('private-test-field', $icon);
    }
}
