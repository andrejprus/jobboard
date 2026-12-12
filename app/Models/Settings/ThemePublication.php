<?php

namespace App\Models\Settings;

use Illuminate\Database\Eloquent\Model;

/**
 * @property array<string,string> $tokens
 */
final class ThemePublication extends Model
{
    public $timestamps = false;

    protected $fillable = ['publisher_id', 'restored_from_id', 'tokens', 'published_at'];

    protected function casts(): array
    {
        return ['tokens' => 'array', 'restored_from_id' => 'integer', 'published_at' => 'immutable_datetime'];
    }
}
