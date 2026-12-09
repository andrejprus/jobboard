<?php

namespace App\Data\Applications;

final readonly class ApplicationSubmission
{
    /** @param array{path: string, name: string}|null $upload */
    public function __construct(
        public ?int $resumeVersionId = null,
        public ?string $coverLetter = null,
        public ?string $screeningKey = null,
        public array $screeningAnswers = [],
        public ?array $upload = null,
    ) {}

    /** @param array{path: string, name: string}|null $upload */
    public static function fromValidated(array $data, ?array $upload): self
    {
        return new self(
            isset($data['resume_version_id']) ? (int) $data['resume_version_id'] : null,
            $data['cover_letter'] ?? null,
            $data['screening_key'] ?? null,
            $data['screening_answers'] ?? [],
            $upload,
        );
    }
}
