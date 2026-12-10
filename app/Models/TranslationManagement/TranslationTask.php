<?php

namespace App\Models\TranslationManagement;

use App\Enums\TranslationManagement\TranslationProvider;
use App\Enums\TranslationManagement\TranslationTaskItemStatus;
use App\Enums\TranslationManagement\TranslationTaskSelection;
use App\Enums\TranslationManagement\TranslationTaskStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @phpstan-type Item array{key: string, domain: string, source_hash: string, revision: int, characters: int, status: string, attempts: int, retryable: bool, code: ?string}
 *
 * @property int $id
 * @property int $actor_id
 * @property string $locale
 * @property TranslationProvider $provider
 * @property TranslationTaskSelection $selection
 * @property TranslationTaskStatus $status
 * @property list<Item> $items
 * @property int $estimated_characters
 * @property int $characters
 * @property int $uncertain_characters
 * @property int $lease_characters
 * @property bool $truncated
 * @property ?string $lease_token
 * @property ?Carbon $lease_expires_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
final class TranslationTask extends Model
{
    public const MAX_ATTEMPTS = 3;

    protected $fillable = [
        'actor_id', 'locale', 'provider', 'selection', 'status', 'items', 'estimated_characters',
        'characters', 'uncertain_characters', 'lease_characters', 'truncated', 'lease_token', 'lease_expires_at',
    ];

    protected function casts(): array
    {
        return [
            'provider' => TranslationProvider::class,
            'selection' => TranslationTaskSelection::class,
            'status' => TranslationTaskStatus::class,
            'items' => 'array',
            'estimated_characters' => 'integer',
            'characters' => 'integer',
            'uncertain_characters' => 'integer',
            'lease_characters' => 'integer',
            'truncated' => 'boolean',
            'lease_expires_at' => 'datetime',
        ];
    }

    public function leaseActive(): bool
    {
        return $this->lease_token !== null && $this->lease_expires_at?->isFuture();
    }

    public function canProcess(): bool
    {
        return $this->status === TranslationTaskStatus::Ready
            || ($this->status === TranslationTaskStatus::Processing && ! $this->leaseActive());
    }

    /** @param Item $item */
    public static function retryable(array $item): bool
    {
        return $item['status'] === TranslationTaskItemStatus::Failed->value && $item['retryable']
            && $item['attempts'] < self::MAX_ATTEMPTS;
    }

    public function canRetry(): bool
    {
        return $this->status === TranslationTaskStatus::Failed && array_any($this->items, self::retryable(...));
    }
}
