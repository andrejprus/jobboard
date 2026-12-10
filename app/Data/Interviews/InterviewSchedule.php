<?php

namespace App\Data\Interviews;

use App\Enums\Interviews\InterviewFormat;
use App\Services\ContentManagement\RichTextDocument;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;

final readonly class InterviewSchedule
{
    public const int INSTRUCTIONS_LIMIT = 4000;

    /** @param array{instructions?: ?string, instructions_document?: ?array} $preparation */
    public function __construct(
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public InterviewFormat $format,
        public ?int $organizerId = null,
        public ?string $timezone = null,
        public ?string $location = null,
        public ?string $contact = null,
        public array $preparation = [],
    ) {}

    public static function fromValidated(array $data): self
    {
        $data = RichTextDocument::withPlainFields($data, ['instructions' => self::INSTRUCTIONS_LIMIT]);

        return new self(
            CarbonImmutable::parse($data['starts_at'])->utc(),
            CarbonImmutable::parse($data['ends_at'])->utc(),
            InterviewFormat::from($data['format']),
            isset($data['organizer_id']) ? (int) $data['organizer_id'] : null,
            $data['timezone'] ?? null,
            $data['location'] ?? null,
            $data['contact'] ?? null,
            Arr::only($data, ['instructions', 'instructions_document']),
        );
    }
}
