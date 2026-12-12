<?php

namespace App\Models\ContentManagement;

use App\Models\Localization\ManagedLocale;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array<string,mixed>|null $body_document
 * @property \Illuminate\Support\Carbon|null $published_at
 */
final class EditorialPublication extends Model
{
    protected $table = 'platform_content';

    protected function casts(): array
    {
        return ['body_document' => 'array', 'published_at' => 'datetime'];
    }

    /** @return BelongsTo<ManagedLocale, $this> */
    public function language(): BelongsTo
    {
        return $this->belongsTo(ManagedLocale::class, 'locale', 'code');
    }
}
