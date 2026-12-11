<?php

namespace App\Models\Seo;

use Illuminate\Database\Eloquent\Model;

final class SeoTemplate extends Model
{
    protected $fillable = ['locale', 'type', 'data', 'version'];

    protected function casts(): array
    {
        return ['data' => 'array', 'version' => 'integer'];
    }
}
