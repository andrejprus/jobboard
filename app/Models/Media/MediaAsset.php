<?php

namespace App\Models\Media;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property array<string, string>|null $alt_text
 * @property list<string>|null $excluded_alt_locales
 */
final class MediaAsset extends Model
{
    protected $fillable = ['code', 'path', 'name', 'mime', 'size_bytes', 'width', 'height', 'sha256', 'source', 'license', 'license_url', 'source_url', 'attribution', 'excluded_alt_locales', 'alt_text', 'synthetic'];

    protected $hidden = ['path', 'excluded_alt_locales'];

    protected function casts(): array
    {
        return ['alt_text' => 'array', 'excluded_alt_locales' => 'array', 'synthetic' => 'boolean'];
    }

    /** @return HasMany<MediaAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(MediaAttachment::class);
    }
}
