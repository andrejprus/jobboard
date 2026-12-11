<?php

namespace App\Models\Icons;

use Illuminate\Database\Eloquent\Model;

final class IconEntry extends Model
{
    protected $fillable = [
        'code', 'library', 'icon_name', 'variant', 'category', 'tags', 'label', 'description',
        'aliases', 'is_active', 'sort_order', 'library_version',
    ];

    protected function casts(): array
    {
        return ['tags' => 'array', 'aliases' => 'array', 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }
}
