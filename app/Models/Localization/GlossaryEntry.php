<?php

namespace App\Models\Localization;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $source_locale
 * @property string $target_locale
 * @property string $source_term
 * @property string $preferred_translation
 * @property string $context
 * @property string|null $notes
 * @property list<string> $alternatives
 * @property list<string> $forbidden
 * @property bool $is_required
 */
final class GlossaryEntry extends Model
{
    protected $table = 'translation_glossary';

    protected $fillable = [
        'source_locale', 'target_locale', 'source_term', 'source_normalized',
        'preferred_translation', 'preferred_normalized', 'context', 'context_normalized',
        'notes', 'alternatives', 'forbidden', 'is_required',
    ];

    protected function casts(): array
    {
        return ['alternatives' => 'array', 'forbidden' => 'array', 'is_required' => 'boolean'];
    }

    public static function normalize(string $text): string
    {
        return mb_convert_case(Str::squish($text), MB_CASE_FOLD, 'UTF-8');
    }
}
