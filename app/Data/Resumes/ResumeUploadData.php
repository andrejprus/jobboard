<?php

namespace App\Data\Resumes;

use App\Models\Resumes\Resume;

final readonly class ResumeUploadData
{
    public function __construct(public string $title, public string $language, public string $visibility, public bool $makeDefault) {}

    public static function fromValidated(array $data): self
    {
        return new self($data['title'], $data['language'], Resume::canonicalVisibility($data['visibility'] ?? 'private'), (bool) ($data['is_default'] ?? false));
    }

    /** @return array{title: string, language: string, visibility: string, is_primary: bool} */
    public function attributes(): array
    {
        return ['title' => $this->title, 'language' => $this->language, 'visibility' => $this->visibility, 'is_primary' => $this->makeDefault];
    }
}
