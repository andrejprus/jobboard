<?php

namespace App\Services\Integrations;

use App\Support\Integrations\WebpImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class CareerFileStorage
{
    private const PREFIXES = ['career-avatars/', 'career-certificates/', 'career-portfolio/'];

    private const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    public static function store(UploadedFile $file, string $directory, string $kind): array
    {
        $name = self::filename($file->getClientOriginalName());
        if ($kind === 'image') {
            $image = WebpImage::fromUpload($file, $directory === 'career-avatars' ? 'avatar' : 'image');
            $path = $directory.'/'.Str::uuid().'.webp';
            abort_unless(Storage::disk('local')->put($path, $image->bytes), 503, __('errors.document_store_failed'));
            $name = pathinfo($name, PATHINFO_FILENAME).'.webp';
            $mime = 'image/webp';
        } else {
            $path = $file->store($directory, 'local');
            abort_unless(is_string($path), 503, __('errors.document_store_failed'));
            $mime = $file->getMimeType() ?? 'application/octet-stream';
        }

        return [
            'id' => (string) Str::uuid(),
            'kind' => $kind,
            'path' => $path,
            'name' => $name,
            'mime' => $mime,
        ];
    }

    public static function read(array $asset, bool $inline = false): StreamedResponse
    {
        $path = self::path($asset);
        $disk = Storage::disk('local');

        $headers = ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'];
        if ($inline && in_array($asset['mime'] ?? null, self::IMAGE_TYPES, true)) {
            return $disk->response($path, self::filename($asset['name'] ?? 'image'), $headers + ['Content-Type' => $asset['mime']]);
        }

        return $disk->download($path, self::filename($asset['name'] ?? 'document'), $headers + ['Content-Type' => 'application/octet-stream']);
    }

    public static function inlineImagePath(array $asset): ?string
    {
        return in_array($asset['mime'] ?? null, self::IMAGE_TYPES, true) ? self::path($asset) : null;
    }

    public static function remove(?string $path): void
    {
        if ($path && self::safe($path)) {
            Storage::disk('local')->delete($path);
        }
    }

    private static function path(array $asset): string
    {
        $path = $asset['path'] ?? '';
        abort_unless(self::safe($path) && Storage::disk('local')->exists($path), 404);

        return $path;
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
