<?php

namespace App\Models\Jobs;

use App\Models\JobCategories\ReferenceEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * @property array<string, mixed>|null $facts
 * @property string $number
 * @property string $title
 * @property string $employer
 * @property string $municipality
 * @property string $expires_on
 * @property string $published_on
 * @property string $summary
 * @property string|null $currency
 * @property string|null $pay_basis
 * @property string|null $lpk
 * @property string|float|null $pay
 */
final class UztVacancy extends Model
{
    public const ZONE = 'Europe/Vilnius';

    public const DATASET = 'https://data.gov.lt/datasets/2894/?resource_version=211';

    public const LICENSE = 'https://creativecommons.org/licenses/by/4.0/';

    public const GEOGRAPHY_REVISION = 'uzt:municipalities:revision';

    protected $fillable = ['number', 'profession_id', 'lpk', 'title', 'employer', 'municipality', 'summary',
        'pay', 'pay_basis', 'currency', 'published_on', 'expires_on', 'listed', 'facts'];

    protected function casts(): array
    {
        return ['facts' => 'array'];
    }

    protected static function booted(): void
    {
        self::created(static fn () => self::invalidateGeography());
        self::updated(static function (self $vacancy): void {
            if ($vacancy->wasChanged(['published_on', 'expires_on', 'municipality', 'listed', 'profession_id', 'facts', 'pay'])) {
                self::invalidateGeography();
            }
        });
        self::deleted(static fn () => self::invalidateGeography());
    }

    public static function invalidateGeography(): void
    {
        DB::afterCommit(static fn () => Cache::forever(self::GEOGRAPHY_REVISION, (string) Str::uuid()));
    }

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function profession(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class);
    }

    /** @param Builder<self> $query */
    public function scopeAvailable(Builder $query): void
    {
        $today = now(self::ZONE)->toDateString();
        $query->where('listed', true)->where('published_on', '<=', $today)->where('expires_on', '>=', $today);
    }

    public function originalUrl(): string
    {
        return 'https://portal.uzt.lt/LDBPortal/Pages/PositionOpeningPublic/PublicOpenPositionCard.aspx?branch=POSearch&itemNr='.rawurlencode($this->number);
    }
}
