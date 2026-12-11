<?php

namespace App\Models\Seo;

use Illuminate\Database\Eloquent\Model;

final class SeoSetting extends Model
{
    protected $fillable = ['locale', 'data', 'version'];

    protected function casts(): array
    {
        return ['data' => 'array', 'version' => 'integer'];
    }
}
