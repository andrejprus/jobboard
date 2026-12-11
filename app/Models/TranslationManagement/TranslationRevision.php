<?php

namespace App\Models\TranslationManagement;

use App\Enums\TranslationManagement\TranslationSource;
use App\Enums\TranslationManagement\TranslationStatus;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $locale
 * @property string $key
 * @property int $revision
 * @property string|null $text
 * @property string|null $previous_text
 * @property TranslationStatus $status
 * @property TranslationStatus $previous_status
 * @property TranslationSource $source
 * @property string $source_hash
 * @property int|null $actor_id
 * @property int|null $reviewer_id
 * @property string|null $comment
 * @property Carbon $created_at
 * @property Carbon|null $published_at
 */
final class TranslationRevision extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'locale', 'key', 'revision', 'text', 'previous_text', 'status', 'previous_status',
        'source', 'source_hash', 'actor_id', 'reviewer_id', 'comment', 'published_at',
    ];

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id')->where('is_demo', true)->where('is_admin', true);
    }

    /** @return HasMany<self, $this> */
    public function versionsOfKey(): HasMany
    {
        return $this->hasMany(self::class, 'key', 'key');
    }

    /** @param Builder<self> $query */
    public function scopeLatestPerEntry(Builder $query): void
    {
        $query->whereDoesntHave('versionsOfKey', fn (Builder $versions) => $versions
            ->whereColumn($versions->getModel()->qualifyColumn('locale'), $this->qualifyColumn('locale'))
            ->whereColumn($versions->getModel()->qualifyColumn('revision'), '>', $this->qualifyColumn('revision')));
    }

    protected function casts(): array
    {
        return [
            'revision' => 'integer',
            'status' => TranslationStatus::class,
            'previous_status' => TranslationStatus::class,
            'source' => TranslationSource::class,
            'published_at' => 'datetime',
        ];
    }
}
