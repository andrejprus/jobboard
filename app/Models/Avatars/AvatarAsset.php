<?php

namespace App\Models\Avatars;

use App\Models\Users\User;
use Database\Factories\Avatars\MediaFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

#[UseFactory(MediaFactory::class)]
final class AvatarAsset extends Model
{
    /** @use HasFactory<MediaFactory> */
    use HasFactory;

    protected $fillable = ['source', 'key', 'name', 'path', 'sha256', 'width', 'height', 'mime', 'assignable'];

    protected static function booted(): void
    {
        self::deleting(static function (self $asset): bool {
            return ! $asset->users()->exists();
        });
    }

    protected function casts(): array
    {
        return ['width' => 'integer', 'height' => 'integer', 'assignable' => 'boolean'];
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function isAvailable(): bool
    {
        if (! preg_match('~^avatars/(?:tabler|uploaded|fixtures)/[a-zA-Z0-9._-]+\.(?:png|jpe?g|webp)$~D', $this->path)) {
            return false;
        }
        $local = Storage::disk('local')->path($this->path);

        return ! is_link($local) && is_file($local);
    }

    public function matchesChecksum(): bool
    {
        return $this->diskChecksum() === $this->sha256;
    }

    public function matchesImageMetadata(): bool
    {
        if (! $this->isAvailable()) {
            return false;
        }
        $size = @getimagesize(Storage::disk('local')->path($this->path));

        return $size !== false && $size[0] === $this->width && $size[1] === $this->height
            && in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)
            && $size['mime'] === $this->mime;
    }

    public function verified(): bool
    {
        return $this->matchesChecksum() && $this->matchesImageMetadata();
    }

    public function diskChecksum(): ?string
    {
        if (! $this->isAvailable()) {
            return null;
        }

        return hash_file('sha256', Storage::disk('local')->path($this->path)) ?: null;
    }
}
