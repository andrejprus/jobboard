<?php

namespace App\Data\Resumes;

use App\Enums\Resumes\ResumeVisibility;

final readonly class ResumeUploadData
{
    public function __construct(public string $title, public string $language, public ResumeVisibility $visibility, public bool $makeDefault) {}

    public static function fromValidated(array $data): self
    {
        return new self($data['title'], $data['language'], ResumeVisibility::from($data['visibility'] ?? ResumeVisibility::Private->value)->canonical(), (bool) ($data['is_default'] ?? false));
    }

    /** @return array{title: string, language: string, visibility: ResumeVisibility, is_primary: bool} */
    public function attributes(): array
    {
        return ['title' => $this->title, 'language' => $this->language, 'visibility' => $this->visibility, 'is_primary' => $this->makeDefault];
    }
}
