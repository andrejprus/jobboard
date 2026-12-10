<?php

namespace App\Data\TalentPools;

use App\Services\ContentManagement\RichTextDocument;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;

final readonly class TalentPoolEntry
{
    public const int NOTE_LIMIT = 4000;

    /**
     * @param  array<array-key, string>  $tags
     * @param  array{note?: ?string, note_document?: ?array}  $noteFields
     */
    public function __construct(
        public CarbonImmutable $retainUntil,
        public array $tags = [],
        public array $noteFields = [],
        public ?CarbonImmutable $remindAt = null,
    ) {}

    public static function fromValidated(array $data): self
    {
        $data = RichTextDocument::withPlainFields($data, ['note' => self::NOTE_LIMIT]);

        return new self(
            CarbonImmutable::parse($data['retain_until'])->utc()->endOfDay(),
            $data['tags'] ?? [],
            Arr::only($data, ['note', 'note_document']),
            isset($data['remind_at']) ? CarbonImmutable::parse($data['remind_at'])->utc() : null,
        );
    }

    /** @return array{tags: string, note?: ?string, note_document?: ?string, retain_until: string, remind_at: ?string} */
    public function attributes(): array
    {
        $note = $this->noteFields;
        if (isset($note['note_document'])) {
            $note['note_document'] = json_encode($note['note_document'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        }

        return [
            'tags' => json_encode($this->tags, JSON_THROW_ON_ERROR),
            ...$note,
            'retain_until' => $this->retainUntil->format('Y-m-d H:i:s'),
            'remind_at' => $this->remindAt?->format('Y-m-d H:i:s'),
        ];
    }
}
