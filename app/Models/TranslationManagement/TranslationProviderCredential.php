<?php

namespace App\Models\TranslationManagement;

use App\Enums\TranslationManagement\TranslationProvider;
use Illuminate\Database\Eloquent\Model;

/**
 * @property TranslationProvider $provider
 * @property bool $enabled
 * @property bool $uses_environment
 * @property string|null $secret
 */
final class TranslationProviderCredential extends Model
{
    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return [
            'provider' => TranslationProvider::class,
            'enabled' => 'boolean',
            'uses_environment' => 'boolean',
            'secret' => 'encrypted',
        ];
    }
}
