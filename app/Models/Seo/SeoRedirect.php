<?php

namespace App\Models\Seo;

use Illuminate\Database\Eloquent\Model;

final class SeoRedirect extends Model
{
    protected $fillable = ['source_path', 'target_path', 'status', 'enabled', 'version'];

    protected function casts(): array
    {
        return ['status' => 'integer', 'enabled' => 'boolean', 'version' => 'integer'];
    }
}
