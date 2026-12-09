<?php

namespace App\Support\Candidates;

use App\Models\Candidate\ProfileEntry;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ProfileAssets
{
    private const PREFIXES = ['career-avatars/', 'career-certificates/', 'career-portfolio/'];

    private const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public static function store(UploadedFile $file, string $directory, string $kind): array
    {
        $path = $file->store($directory, 'local');
        abort_unless(is_string($path), 503, 'The document could not be stored.');

        return [
            'id' => (string) Str::uuid(),
            'kind' => $kind,
            'path' => $path,
            'name' => self::filename($file->getClientOriginalName()),
            'mime' => $file->getMimeType() ?? 'application/octet-stream',
        ];
    }

    public static function read(array $asset, bool $inline = false): StreamedResponse
    {
        $path = $asset['path'] ?? '';
        $disk = Storage::disk('local');
        abort_unless(self::safe($path) && $disk->exists($path), 404);

        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        if ($inline && in_array($asset['mime'] ?? null, self::IMAGE_TYPES, true)) {
            return $disk->response($path, self::filename($asset['name'] ?? 'image'), $headers + ['Content-Type' => $asset['mime']]);
        }

        return $disk->download($path, self::filename($asset['name'] ?? 'document'), $headers + ['Content-Type' => 'application/octet-stream']);
    }

    public static function remove(?string $path): void
    {
        if ($path && self::safe($path)) {
            Storage::disk('local')->delete($path);
        }
    }

    public static function avatarUrl(array $profile, int $userId, string $audience, ?int $companyId = null): ?string
    {
        if (empty($profile['avatar_path'])) {
            return $profile['avatar'] ?? null;
        }

        if ($audience === 'candidate') {
            return route('audience.candidate.profile.avatar.show', [], false);
        }

        $name = "audience.{$audience}.candidate-avatar";

        return Route::has($name) ? route($name, array_filter(['candidate' => $userId, 'company_id' => $companyId]), false) : null;
    }

    public static function portfolioProjection(ProfileEntry $entry, string $audience, ?int $companyId = null): array
    {
        $assets = [];
        foreach ($entry->data['attachment_files'] ?? [] as $asset) {
            $name = $audience === 'candidate' ? 'audience.candidate.profile.entries.assets' : "audience.{$audience}.candidate-portfolio.asset";
            if (! Route::has($name)) {
                continue;
            }

            $parameters = ['id' => $entry->id, 'asset' => $asset['id']];
            if ($audience !== 'candidate') {
                $parameters += array_filter(['candidate' => $entry->user_id, 'company_id' => $companyId]);
            }

            $assets[] = [
                'id' => $asset['id'], 'name' => $asset['name'], 'kind' => $asset['kind'],
                'url' => route($name, $parameters, false),
            ];
        }

        return [
            'id' => $entry->id, 'type' => $entry->type,
            'details' => array_intersect_key($entry->data, array_flip(['title', 'description', 'project_url', 'repository_url', 'completed_at', 'visibility', 'skill_ids'])),
            'assets' => $assets,
        ];
    }

    private static function safe(string $path): bool
    {
        return Str::startsWith($path, self::PREFIXES) && ! str_contains($path, '\\')
            && array_intersect(['', '.', '..'], explode('/', $path)) === [];
    }

    private static function filename(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));

        return $name === '' || preg_match('/[\x00-\x1F\x7F]/', $name) ? 'document' : mb_substr($name, 0, 200);
    }
}
