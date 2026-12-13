<?php

namespace App\Models\Jobs;

use App\Enums\Jobs\PartnerFeed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property PartnerFeed $feed
 * @property string $number
 * @property string $original_id
 * @property string $title
 * @property string|null $employer
 * @property string|null $location
 * @property string|null $category
 * @property string|null $pay_min
 * @property string|null $pay_max
 * @property string $expires_on
 */
final class PartnerVacancy extends Model
{
    protected function casts(): array
    {
        return ['feed' => PartnerFeed::class];
    }

    /** @param Builder<self> $query */
    public function scopeAvailable(Builder $query, PartnerFeed $feed): void
    {
        $today = $feed->today();
        $query->where('feed', $feed->value)->where('listed', true)
            ->where('published_on', '<=', $today)->where('expires_on', '>=', $today);
    }
}
