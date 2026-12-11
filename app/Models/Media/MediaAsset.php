<?php

namespace App\Models\Media;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property array<string, string>|null $alt_text */
final class MediaAsset extends Model
{
    protected $fillable = ['code', 'path', 'name', 'mime', 'size_bytes', 'width', 'height', 'sha256', 'source', 'license', 'license_url', 'source_url', 'attribution', 'alt_text', 'synthetic'];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['alt_text' => 'array', 'synthetic' => 'boolean'];
    }

    /** @return HasMany<MediaAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(MediaAttachment::class);
    }
}
