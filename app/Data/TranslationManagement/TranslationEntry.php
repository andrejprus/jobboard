<?php

namespace App\Data\TranslationManagement;

use App\Enums\TranslationManagement\TranslationSource;
use App\Enums\TranslationManagement\TranslationStatus;
use App\Models\TranslationManagement\TranslationRevision;

final readonly class TranslationEntry
{
    public function __construct(
        public TranslationKey $definition,
        public string $locale,
        public ?TranslationRevision $latest,
        public ?string $shippedText,
        public ?string $publishedOverride,
    ) {}

    public function text(): ?string
    {
        return $this->hasUnpublishedRevision() ? $this->latest?->text : $this->publicText();
    }

    public function publicText(): ?string
    {
        return $this->publishedOverride ?? $this->shippedText;
    }

    public function status(): TranslationStatus
    {
        if ($this->latest !== null && $this->latest->source_hash !== $this->definition->sourceHash()) {
            return TranslationStatus::Outdated;
        }

        if ($this->hasUnpublishedRevision() && $this->latest !== null) {
            return $this->latest->status;
        }

        return $this->publicText() === null ? TranslationStatus::Missing : TranslationStatus::Published;
    }

    public function source(): ?TranslationSource
    {
        if ($this->hasUnpublishedRevision()) {
            return $this->latest?->source;
        }
        if ($this->publishedOverride !== null) {
            return $this->latest->source ?? TranslationSource::Imported;
        }

        return $this->shippedText === null ? null : TranslationSource::LanguageFile;
    }

    public function countsAsTranslated(): bool
    {
        $text = $this->publicText();
        if ($text === null || ($this->publishedOverride !== null && $this->status() === TranslationStatus::Outdated)) {
            return false;
        }

        return $this->locale === 'en'
            || trim($text) !== trim($this->definition->sourceText)
            || preg_match('/\p{L}{3}/u', $text) === 0
            || ($this->latest?->status === TranslationStatus::Published && $this->latest->reviewer_id !== null
                && $this->publishedOverride === $this->latest->text);
    }

    private function hasUnpublishedRevision(): bool
    {
        return $this->latest !== null && ! in_array($this->latest->status, [TranslationStatus::Published, TranslationStatus::Missing], true);
    }
}
