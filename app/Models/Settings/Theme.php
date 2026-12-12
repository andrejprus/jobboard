<?php

namespace App\Models\Settings;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property array<string,string> $draft_tokens
 */
final class Theme extends Model
{
    public const LIGHT = 'light';

    public const INITIAL_REVISION = 1;

    protected $fillable = ['code', 'draft_tokens', 'revision'];

    protected function casts(): array
    {
        return ['revision' => 'integer', 'draft_tokens' => 'array'];
    }

    /** @return HasMany<ThemePublication, $this> */
    public function publications(): HasMany
    {
        return $this->hasMany(ThemePublication::class);
    }
}
