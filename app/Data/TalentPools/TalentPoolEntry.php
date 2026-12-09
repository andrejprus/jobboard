<?php

namespace App\Data\TalentPools;

use Carbon\CarbonImmutable;

final readonly class TalentPoolEntry
{
    /** @param array<array-key, string> $tags */
    public function __construct(
        public CarbonImmutable $retainUntil,
        public array $tags = [],
        public ?string $note = null,
        public ?CarbonImmutable $remindAt = null,
    ) {}

    public static function fromValidated(array $data): self
    {
        return new self(
            CarbonImmutable::parse($data['retain_until'])->utc()->endOfDay(),
            $data['tags'] ?? [],
            $data['note'] ?? null,
            isset($data['remind_at']) ? CarbonImmutable::parse($data['remind_at'])->utc() : null,
        );
    }

    /** @return array{tags: string, note: ?string, retain_until: string, remind_at: ?string} */
    public function attributes(): array
    {
        return [
            'tags' => json_encode($this->tags, JSON_THROW_ON_ERROR),
            'note' => $this->note,
            'retain_until' => $this->retainUntil->format('Y-m-d H:i:s'),
            'remind_at' => $this->remindAt?->format('Y-m-d H:i:s'),
        ];
    }
}
