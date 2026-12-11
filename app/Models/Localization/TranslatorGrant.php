<?php

namespace App\Models\Localization;

use Illuminate\Database\Eloquent\Model;

/**
 * @property list<string> $locales
 * @property list<string> $domains
 */
final class TranslatorGrant extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $fillable = ['user_id', 'locales', 'domains'];

    protected function casts(): array
    {
        return ['locales' => 'array', 'domains' => 'array'];
    }
}
