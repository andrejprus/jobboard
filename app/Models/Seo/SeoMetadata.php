<?php

namespace App\Models\Seo;

use Illuminate\Database\Eloquent\Model;

final class SeoMetadata extends Model
{
    protected $table = 'seo_metadata';

    protected $fillable = ['locale', 'path', 'data', 'version'];

    protected function casts(): array
    {
        return ['data' => 'array', 'version' => 'integer'];
    }
}
