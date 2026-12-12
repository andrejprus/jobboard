<?php

namespace App\Models\Seo;

use Illuminate\Database\Eloquent\Model;

/** @property array<string, mixed>|null $published_data */
final class SeoLandingPage extends Model
{
    protected $fillable = ['locale', 'slug', 'title', 'summary', 'body', 'search_path', 'approved', 'indexable', 'published_at', 'version'];

    protected function casts(): array
    {
        return [
            'approved' => 'boolean', 'indexable' => 'boolean', 'published_at' => 'datetime', 'version' => 'integer',
            'published_data' => 'array', 'published_indexable' => 'boolean',
        ];
    }
}
