<?php

namespace App\Models\ContentManagement;

use App\Enums\TranslationManagement\TranslationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $slug
 * @property string $locale
 * @property int $version
 * @property TranslationStatus $status
 * @property string $title
 * @property string $body
 * @property string|null $body_document
 * @property int|null $actor_id
 * @property Carbon|null $published_at
 * @property Carbon|null $created_at
 */
final class PlatformContentRevision extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['version' => 'integer', 'status' => TranslationStatus::class, 'published_at' => 'datetime'];
    }
}
