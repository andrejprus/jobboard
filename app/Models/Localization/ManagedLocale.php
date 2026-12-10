<?php

namespace App\Models\Localization;

use App\Enums\Localization\LocaleDirection;
use Illuminate\Database\Eloquent\Model;
use Spatie\Translatable\HasTranslations;

final class ManagedLocale extends Model
{
    use HasTranslations;

    protected $table = 'managed_languages';

    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['name', 'native_name', 'direction', 'fallback_locale', 'active', 'is_default', 'is_required', 'sort_order', 'activated_at'];

    public array $translatable = ['labels'];

    protected function casts(): array
    {
        return [
            'direction' => LocaleDirection::class,
            'active' => 'boolean',
            'is_default' => 'boolean',
            'is_required' => 'boolean',
            'sort_order' => 'integer',
            'activated_at' => 'immutable_datetime',
        ];
    }
}
