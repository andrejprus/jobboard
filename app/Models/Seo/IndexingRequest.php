<?php

namespace App\Models\Seo;

use App\Enums\Seo\IndexingStatus;
use App\Enums\Seo\IndexingType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property IndexingType $type
 * @property IndexingStatus $status
 * @property CarbonImmutable|null $review_at
 */
final class IndexingRequest extends Model
{
    protected $fillable = [
        'job_id', 'slug', 'url', 'type', 'fingerprint', 'status', 'attempts', 'available_at', 'review_at',
        'lease_until', 'lease_token', 'last_http_status', 'error_code', 'sent_at',
    ];

    protected $hidden = ['fingerprint', 'lease_token', 'lease_until', 'review_at', 'slug'];

    protected function casts(): array
    {
        return [
            'job_id' => 'integer', 'type' => IndexingType::class, 'status' => IndexingStatus::class,
            'attempts' => 'integer', 'last_http_status' => 'integer',
            'available_at' => 'immutable_datetime', 'review_at' => 'immutable_datetime',
            'lease_until' => 'immutable_datetime', 'sent_at' => 'immutable_datetime',
        ];
    }

    public function requestsForUrl(): HasMany
    {
        return $this->hasMany(self::class, 'url', 'url');
    }

    public function scopeWhereNewerRequest(Builder $query, bool $exists = true): void
    {
        $query->has('requestsForUrl', $exists ? '>=' : '<', 1, 'and', fn (Builder $related) => $related
            ->whereColumn($related->qualifyColumn('id'), '>', $query->qualifyColumn('id')));
    }

    public function scopeWithoutLiveClaim(Builder $query): void
    {
        $query->whereDoesntHave('requestsForUrl', fn (Builder $related) => $related
            ->where('status', IndexingStatus::Processing)->where('lease_until', '>', now()));
    }
}
