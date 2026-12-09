<?php

namespace App\Data\Interviews;

use App\Enums\Interviews\InterviewFormat;
use Carbon\CarbonImmutable;

final readonly class InterviewSchedule
{
    public function __construct(
        public CarbonImmutable $start,
        public CarbonImmutable $end,
        public InterviewFormat $format,
        public ?int $organizerId = null,
        public ?string $timezone = null,
        public ?string $location = null,
        public ?string $contact = null,
        public ?string $instructions = null,
    ) {}

    public static function fromValidated(array $data): self
    {
        return new self(
            CarbonImmutable::parse($data['starts_at'])->utc(),
            CarbonImmutable::parse($data['ends_at'])->utc(),
            InterviewFormat::from($data['format']),
            isset($data['organizer_id']) ? (int) $data['organizer_id'] : null,
            $data['timezone'] ?? null,
            $data['location'] ?? null,
            $data['contact'] ?? null,
            $data['instructions'] ?? null,
        );
    }
}
