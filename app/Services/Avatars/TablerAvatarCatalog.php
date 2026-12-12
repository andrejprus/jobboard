<?php

namespace App\Services\Avatars;

use App\Models\Avatars\AvatarAsset;
use DomainException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use JsonException;

final class TablerAvatarCatalog
{
    private readonly string $directory;

    public function __construct(?string $directory = null)
    {
        $this->directory = $directory ?? database_path('data/media/avatars/tabler');
    }

    public function verifySources(): int
    {
        return count($this->entries());
    }

    public function hasManifest(): bool
    {
        return is_file($this->directory.'/manifest.json');
    }

    /** @return array{total:int,created:int,unchanged:int,repaired:int} */
    public function import(bool $dryRun = false): array
    {
        $entries = $this->entries();
        $result = ['total' => count($entries), 'created' => 0, 'unchanged' => 0, 'repaired' => 0];
        $found = AvatarAsset::query()->whereIn('sha256', array_column($entries, 'sha256'))->get()->keyBy('sha256');
        if ($found->contains(static fn (AvatarAsset $asset) => $asset->source !== 'tabler')) {
            throw new DomainException('A catalog image conflicts with an existing upload.');
        }
        $keys = AvatarAsset::query()->where('source', 'tabler')->pluck('key')->flip();
        foreach ($entries as $entry) {
            $existing = $found->get($entry['sha256']);
            $path = 'avatars/tabler/'.$entry['sha256'].'.webp';
            $intact = $existing?->path === $path && $existing->matchesChecksum();
            $metadata = [
                'path' => $path, 'width' => $entry['width'], 'height' => $entry['height'],
                'mime' => 'image/webp', 'assignable' => $entry['assignable'] && ($existing->assignable ?? true),
            ];
            if ($intact && ! $existing->fill($metadata)->isDirty()) {
                $result['unchanged']++;

                continue;
            }

            $result[$existing ? 'repaired' : 'created']++;
            if ($dryRun) {
                continue;
            }

            if (! $intact) {
                $this->write($path, $entry);
            }
            if ($existing !== null) {
                $existing->fill($metadata)->save();
            } else {
                $key = $entry['key'];
                if ($keys->has($key)) {
                    $key .= '-'.substr($entry['sha256'], 0, 16);
                }
                AvatarAsset::query()->createOrFirst(['sha256' => $entry['sha256']], [
                    ...$metadata, 'source' => 'tabler', 'key' => $key,
                    'name' => Str::limit(basename($entry['original']), 230, ''),
                ]);
                $keys->put($key, true);
            }
        }

        return $result;
    }

    /** @return array{total:int,duplicates:array,missing:array,corrupt:array,unassigned:int} */
    public function audit(): array
    {
        $assets = AvatarAsset::query()->withCount('users')->lazyById(100);
        $missing = $corrupt = $fingerprints = [];
        $total = $unassigned = 0;
        foreach ($assets as $asset) {
            $total++;
            if (! $asset->users_count) {
                $unassigned++;
            }
            $identity = ['id' => $asset->id, 'key' => $asset->key];
            $checksum = $asset->diskChecksum();
            if ($checksum === null) {
                $missing[] = $identity;

                continue;
            }
            $fingerprints[$checksum][] = $asset->id;
            if ($checksum !== $asset->sha256 || ! $asset->matchesImageMetadata()) {
                $corrupt[] = $identity;
            }
        }

        return [
            'total' => $total,
            'duplicates' => collect($fingerprints)->filter(static fn (array $matches) => count($matches) > 1)
                ->map(static fn (array $matches, string $sha) => ['sha256' => $sha, 'ids' => $matches])->values()->all(),
            'missing' => $missing,
            'corrupt' => $corrupt,
            'unassigned' => $unassigned,
        ];
    }

    private function entries(): array
    {
        if (! $this->hasManifest()) {
            throw new DomainException('The official Tabler ZIP must be prepared locally before import.');
        }
        try {
            $manifest = json_decode((string) file_get_contents($this->directory.'/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new DomainException('Invalid Tabler avatar manifest.', previous: $exception);
        }
        if (! is_array($manifest) || ($manifest['source'] ?? null) !== 'tabler'
            || ! is_string($manifest['version'] ?? null) || trim($manifest['version']) === ''
            || ! is_string($manifest['license'] ?? null) || trim($manifest['license']) === ''
            || ! $this->isSha256($manifest['archive_sha256'] ?? null)
            || ! is_array($manifest['images'] ?? null) || $manifest['images'] === [] || ! array_is_list($manifest['images'])) {
            throw new DomainException('Invalid or empty Tabler avatar manifest.');
        }

        $keys = $hashes = [];
        $entries = [];
        foreach ($manifest['images'] as $image) {
            if (! $this->validEntry($image) || isset($keys[$image['key']]) || isset($hashes[$image['sha256']])) {
                throw new DomainException('Invalid or duplicate Tabler avatar manifest entry.');
            }

            $path = $this->directory.'/images/'.$image['file'];
            $dimensions = is_file($path) && ! is_link($path) ? @getimagesize($path) : false;
            if ($dimensions === false || $dimensions[2] !== IMAGETYPE_WEBP
                || $dimensions[0] !== $image['width'] || $dimensions[1] !== $image['height']
                || hash_file('sha256', $path) !== $image['sha256']) {
                throw new DomainException('A local Tabler avatar is missing, invalid, or has an unexpected checksum: '.$image['file']);
            }

            $keys[$image['key']] = $hashes[$image['sha256']] = true;
            $entries[] = $image;
        }

        return $entries;
    }

    private function validEntry(mixed $image): bool
    {
        return is_array($image)
            && is_string($image['key'] ?? null) && preg_match('/^[a-z0-9][a-z0-9_-]{0,99}$/D', $image['key']) === 1
            && is_string($image['file'] ?? null) && preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,127}\.webp$/D', $image['file']) === 1
            && is_string($image['original'] ?? null) && $image['original'] !== ''
            && $this->isSha256($image['sha256'] ?? null)
            && is_int($image['width'] ?? null) && $image['width'] >= 1 && $image['width'] <= 4096
            && is_int($image['height'] ?? null) && $image['height'] >= 1 && $image['height'] <= 4096
            && is_bool($image['assignable'] ?? null);
    }

    private function isSha256(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/D', $value) === 1;
    }

    private function write(string $path, array $entry): void
    {
        $disk = Storage::disk('local');
        $contents = file_get_contents($this->directory.'/images/'.$entry['file']);
        if ($contents === false || hash('sha256', $contents) !== $entry['sha256']) {
            throw new DomainException('The local Tabler avatar changed during import.');
        }

        $temporary = 'avatars/staging/'.Str::uuid().'.webp';
        try {
            if (! $disk->put($temporary, $contents) || ! $disk->move($temporary, $path)) {
                throw new DomainException('Could not write an avatar to the local disk.');
            }
        } finally {
            $disk->delete($temporary);
        }
    }
}
