<?php

namespace App\Models\Seo;

use Illuminate\Database\Eloquent\Model;

/**
 * @property array<string,mixed> $data
 */
final class SeoTemplate extends Model
{
    protected $fillable = ['locale', 'type', 'data', 'version'];

    protected function casts(): array
    {
        return ['data' => 'array', 'version' => 'integer'];
    }
}
