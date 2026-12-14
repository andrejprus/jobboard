<?php

namespace App\Models\Jobs;

use App\Enums\JobCategories\ReferenceKind;
use App\Enums\Jobs\PartnerFeed;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\ReferenceEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * @property PartnerFeed $feed
 * @property array<string, mixed>|null $facts
 * @property string $number
 * @property string $original_id
 * @property string $title
 * @property string|null $employer
 * @property string|null $location
 * @property string|null $category
 * @property int|null $country_id
 * @property int|null $region_id
 * @property int|null $city_id
 * @property int|null $category_id
 * @property int|null $subcategory_id
 * @property int|null $profession_id
 * @property string|null $pay_min
 * @property string|null $pay_max
 * @property string $expires_on
 */
final class PartnerVacancy extends Model
{
    public const REVISION = 'partner:vacancies:revision';

    protected function casts(): array
    {
        return ['feed' => PartnerFeed::class, 'facts' => 'array'];
    }

    protected static function booted(): void
    {
        self::created(static fn () => self::invalidate());
        self::updated(static fn () => self::invalidate());
        self::deleted(static fn () => self::invalidate());
    }

    public static function invalidate(): void
    {
        DB::afterCommit(static fn () => Cache::forever(self::REVISION, (string) Str::uuid()));
    }

    /** @return BelongsTo<Country, $this> */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    /** @return BelongsTo<Region, $this> */
    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    /** @return BelongsTo<City, $this> */
    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function jobCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id');
    }

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class)->where('kind', ReferenceKind::Subcategories);
    }

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function profession(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class)->where('kind', ReferenceKind::Professions);
    }

    /** @param Builder<self> $query */
    public function scopeAvailable(Builder $query, ?PartnerFeed $feed = null): void
    {
        $query->where('listed', true)->where(static function (Builder $feeds) use ($feed): void {
            foreach ($feed ? [$feed] : PartnerFeed::cases() as $source) {
                $today = $source->today();
                $feeds->orWhere(static fn (Builder $rows) => $rows->where('feed', $source->value)
                    ->where('published_on', '<=', $today)->where('expires_on', '>=', $today));
            }
        });
    }
}
