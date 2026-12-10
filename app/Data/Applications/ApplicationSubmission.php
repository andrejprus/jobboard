<?php

namespace App\Data\Applications;

use App\Services\ContentManagement\RichTextDocument;

final readonly class ApplicationSubmission
{
    public const COVER_LETTER_LIMIT = 10000;

    /** @param array{path: string, name: string, field?: string}|null $upload */
    public function __construct(
        public ?int $resumeVersionId = null,
        public ?string $coverLetter = null,
        public ?string $screeningKey = null,
        public array $screeningAnswers = [],
        public ?array $upload = null,
        public ?array $coverLetterDocument = null,
        public ?int $resumeId = null,
    ) {}

    /** @param array{path: string, name: string, field?: string}|null $upload */
    public static function fromValidated(array $data, ?array $upload): self
    {
        $data = RichTextDocument::withPlainFields($data, ['cover_letter' => self::COVER_LETTER_LIMIT]);

        return new self(
            resumeVersionId: isset($data['resume_version_id']) ? (int) $data['resume_version_id'] : null,
            coverLetter: $data['cover_letter'] ?? null,
            screeningKey: $data['screening_key'] ?? null,
            screeningAnswers: $data['screening_answers'] ?? [],
            upload: $upload,
            coverLetterDocument: $data['cover_letter_document'] ?? null,
            resumeId: isset($data['resume_id']) ? (int) $data['resume_id'] : null,
        );
    }

    /** @param list<array{id: int|string, question: string, answer: mixed}> $screening */
    public function fingerprint(array $screening, ?string $uploadFingerprint): string
    {
        $answers = [];
        foreach ($screening as $entry) {
            $answer = $entry['answer'];
            if (is_array($answer)) {
                sort($answer, SORT_STRING);
            } elseif ($answer === 0.0) {
                $answer = 0;
            }
            $answers[$entry['id']] = $answer;
        }
        ksort($answers, SORT_STRING);

        $intent = [
            $this->resumeVersionId,
            $uploadFingerprint,
            $this->coverLetter,
            $this->coverLetterDocument,
            $answers,
        ];
        if ($this->resumeId !== null) {
            $intent[] = $this->resumeId;
        }

        return hash('sha256', json_encode($intent, JSON_THROW_ON_ERROR));
    }
}
