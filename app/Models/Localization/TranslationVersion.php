<?php

namespace App\Models\Localization;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class TranslationVersion extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['locale', 'version', 'entries', 'actor_id'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'entries' => 'object'];
    }

    /**
     * @param  Builder<self>  $query
     * @param  list<string>  $locales
     */
    public function scopeLatestForLocales(Builder $query, array $locales, bool $public = false): void
    {
        $languages = ManagedLocale::query()->whereKey($locales)
            ->when($public, static fn (Builder $languages) => $languages->where('active', true));
        $latest = self::query()
            ->select($this->getQualifiedKeyName())
            ->whereColumn($this->qualifyColumn('locale'), $languages->getModel()->getQualifiedKeyName())
            ->latest('version')->limit(1);

        $query->whereIn($this->getQualifiedKeyName(), $languages->select([])->addSelect(['latest_version_id' => $latest]));
    }
}
