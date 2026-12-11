<?php

namespace App\Models\Seo;

use Illuminate\Database\Eloquent\Model;

final class SeoRevision extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['section', 'record_id', 'actor_id', 'operation', 'changes'];

    protected function casts(): array
    {
        return ['changes' => 'array'];
    }
}
