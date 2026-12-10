<?php

namespace App\Services\TranslationManagement\Providers;

use App\Contracts\TranslationManagement\MachineTranslationProvider;
use App\Data\TranslationManagement\MachineTranslationBatch;
use App\Data\TranslationManagement\MachineTranslationResult;
use App\Enums\TranslationManagement\TranslationProvider;
use App\Enums\TranslationManagement\TranslationSource;
use App\Models\Users\User;
use DOMDocument;
use DOMElement;
use DOMText;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class DeepLProvider implements MachineTranslationProvider
{
    public const TIMEOUT_SECONDS = 7;

    private const PRO_URI = 'https://api.deepl.com/v2/translate';

    private const FREE_URI = 'https://api-free.deepl.com/v2/translate';

    private const TARGETS = [
        'ar', 'bg', 'cs', 'da', 'de', 'el', 'es', 'et', 'fi', 'fr', 'hu', 'id', 'it',
        'ja', 'ko', 'lt', 'lv', 'nb', 'nl', 'pl', 'ro', 'ru', 'sk', 'sl', 'sv', 'tr', 'uk',
    ];

    private const VARIANTS = [
        'en-gb' => 'EN-GB', 'en-us' => 'EN-US', 'pt' => 'PT-PT', 'pt-br' => 'PT-BR',
        'zh' => 'ZH-HANS', 'zh-hans' => 'ZH-HANS', 'zh-cn' => 'ZH-HANS',
        'zh-hant' => 'ZH-HANT', 'zh-tw' => 'ZH-HANT', 'zh-hk' => 'ZH-HANT',
    ];

    private const TOKEN_PATTERN = '/(?<![\w\/]):[a-z][a-z0-9_]*|\{[a-z0-9_-]+\}/iu';

    public function __construct(private readonly ProviderCredentialStore $credentials) {}

    public function configured(): bool
    {
        return $this->credentials->activeKey(TranslationProvider::DeepL) !== null;
    }

    public function supports(string $locale): bool
    {
        return $this->target($locale) !== null;
    }

    public function translate(User $actor, string $locale, array $definitions): MachineTranslationBatch
    {
        if ($definitions === []) {
            return new MachineTranslationBatch([]);
        }
        $key = $this->credentials->activeKey(TranslationProvider::DeepL);
        $target = $this->target($locale);
        if ($key === null || $target === null) {
            return $this->fail(array_keys($definitions), 'provider_unavailable', false, 0);
        }

        $documents = [];
        $tokensByKey = [];
        $characters = 0;
        foreach ($definitions as $translationKey => $definition) {
            [$documents[], $tokensByKey[$translationKey]] = $this->protect($definition->sourceText);
            $characters += mb_strlen($definition->sourceText);
        }

        try {
            $response = Http::asJson()->acceptJson()
                ->withHeaders(['Authorization' => 'DeepL-Auth-Key '.$key])
                ->withOptions(['allow_redirects' => false])
                ->connectTimeout(2)->timeout(self::TIMEOUT_SECONDS)
                ->post(str_ends_with($key, ':fx') ? self::FREE_URI : self::PRO_URI, [
                    'text' => $documents,
                    'source_lang' => 'EN',
                    'target_lang' => $target,
                    'tag_handling' => 'xml',
                    'ignore_tags' => ['x'],
                ]);
        } catch (ConnectionException) {
            return $this->fail(array_keys($definitions), 'provider_error', true, $characters);
        }
        if (! $response->successful()) {
            return $this->fail(array_keys($definitions), 'provider_error', $response->serverError() || $response->status() === 429, $characters);
        }

        $translated = $response->json('translations');
        if (! is_array($translated) || ! array_is_list($translated) || count($translated) !== count($documents)) {
            return $this->fail(array_keys($definitions), 'invalid_output', false, $characters);
        }
        $index = 0;
        $results = [];
        foreach ($tokensByKey as $translationKey => $tokens) {
            $output = $translated[$index++]['text'] ?? null;
            $text = is_string($output) ? $this->restore($output, $tokens) : null;
            if ($text !== null && str_contains($text, $key)) {
                $text = null;
            }
            $results[$translationKey] = new MachineTranslationResult(
                $text, TranslationSource::MachineTranslation, $text === null ? 'invalid_output' : null,
            );
        }

        return new MachineTranslationBatch($results, $characters);
    }

    private function target(string $locale): ?string
    {
        $code = strtolower($locale);
        $base = explode('-', $code)[0];

        return self::VARIANTS[$code] ?? self::VARIANTS[$base] ?? (in_array($base, self::TARGETS, true) ? strtoupper($base) : null);
    }

    /** @param list<string> $keys */
    private function fail(array $keys, string $code, bool $retryable, int $characters): MachineTranslationBatch
    {
        return new MachineTranslationBatch(array_fill_keys(
            $keys, new MachineTranslationResult(null, TranslationSource::MachineTranslation, $code, $retryable),
        ), $characters);
    }

    /** @return array{string, list<string>} */
    private function protect(string $text): array
    {
        preg_match_all(self::TOKEN_PATTERN, $text, $matches, PREG_OFFSET_CAPTURE);
        $protected = '<t>';
        $tokens = [];
        $offset = 0;
        foreach ($matches[0] as [$token, $position]) {
            $protected .= $this->escape(substr($text, $offset, $position - $offset)).'<x>'.count($tokens).'</x>';
            $tokens[] = $token;
            $offset = $position + strlen($token);
        }

        return [$protected.$this->escape(substr($text, $offset)).'</t>', $tokens];
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** @param list<string> $tokens */
    private function restore(string $output, array $tokens): ?string
    {
        if (trim($output) === '' || strlen($output) > 40000 || str_contains($output, "\0")
            || preg_match('/<!\s*(?:DOCTYPE|ENTITY)\b/i', $output)) {
            return null;
        }
        $document = new DOMDocument;
        if (! $document->loadXML($output, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING) || $document->doctype !== null) {
            return null;
        }
        $root = $document->documentElement;
        if ($root === null || $root->tagName !== 't' || $root->hasAttributes()) {
            return null;
        }

        $text = '';
        $seen = [];
        foreach ($root->childNodes as $node) {
            if ($node instanceof DOMText) {
                $text .= $node->textContent;

                continue;
            }
            $token = $node->textContent;
            if (! $node instanceof DOMElement || $node->tagName !== 'x' || $node->hasAttributes()
                || $node->childElementCount !== 0 || ! array_key_exists($token, $tokens) || isset($seen[$token])) {
                return null;
            }
            $text .= $tokens[$token];
            $seen[$token] = true;
        }

        return count($seen) === count($tokens) ? $text : null;
    }
}
