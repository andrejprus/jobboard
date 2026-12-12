<?php

namespace App\Models\Icons;

use App\Support\Icons\LucideIconCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class IconEntry extends Model
{
    protected $fillable = [
        'code', 'library', 'icon_name', 'variant', 'category', 'tags', 'label', 'description',
        'label_key', 'description_key', 'aliases', 'is_active', 'sort_order', 'library_version',
    ];

    protected function casts(): array
    {
        return ['tags' => 'array', 'aliases' => 'array', 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    /**
     * Historical rows retain their original metadata and preferences, never
     * resurfacing in a new selection alongside their Lucide replacements.
     *
     * @param  Builder<IconEntry>  $query
     */
    public function scopeAvailable(Builder $query): void
    {
        $query->where('library', LucideIconCatalog::LIBRARY)->where('is_active', true);
    }

    /** @param  Builder<IconEntry>  $query */
    public function scopeMatching(Builder $query, string $search): void
    {
        $tokens = preg_split('/[^\p{L}\p{N}:.-]+/u', mb_substr($search, 0, 120), flags: PREG_SPLIT_NO_EMPTY) ?: [];
        foreach (array_unique($tokens) as $token) {
            if (in_array(strtolower($token), ['filled', 'outline'], true)) {
                $query->where('variant', strtolower($token));

                continue;
            }
            if (str_contains($token, ':') && ($canonical = LucideIconCatalog::canonical(strtolower($token))) !== null) {
                $query->where('code', $canonical);

                continue;
            }
            $query->where(function (Builder $term) use ($token): void {
                foreach (['code', 'icon_name', 'variant', 'category', 'label', 'description', 'tags', 'aliases'] as $field) {
                    $term->orWhereLike($field, '%'.$token.'%');
                }
            });
        }
    }
}
