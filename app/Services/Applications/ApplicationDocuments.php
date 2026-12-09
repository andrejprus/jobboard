<?php

namespace App\Services\Applications;

use App\Models\Applications\Application;
use App\Models\Resumes\ResumeVersion;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class ApplicationDocuments
{
    public static function isResumePath(string $path): bool
    {
        return str_starts_with($path, 'resumes/')
            && ! str_contains($path, '\\')
            && array_intersect(['', '.', '..'], explode('/', $path)) === [];
    }

    public static function store(string $source, string $filename): string
    {
        $path = Storage::disk('local')->putFileAs('resumes', $source, $filename);
        abort_unless(is_string($path), 503, __('jobboard_messages.resume_store_failed'));

        return $path;
    }

    public static function delete(string $path): void
    {
        Storage::disk('local')->delete($path);
    }

    /** @return array{path: string, filename: string, size: int} */
    public static function download(Application $application): array
    {
        $path = (string) $application->resume_path;
        $disk = Storage::disk('local');
        abort_unless(self::isResumePath($path) && $disk->exists($path), 404);

        return ['path' => $path, 'filename' => self::filename($application), 'size' => $disk->size($path)];
    }

    /**
     * Relocate an existing upload on the same filesystem and preserve the application reference.
     * A failed move leaves the source available for retry.
     */
    public static function relocate(string $path): bool
    {
        if (! self::isResumePath($path)) {
            return false;
        }

        $public = Storage::disk('public');
        $private = Storage::disk('local');
        $source = $public->path($path);
        $target = $private->path($path);

        if (! is_file($source)) {
            return is_file($target);
        }

        if (is_file($target)) {
            if (hash_file('sha256', $source) === hash_file('sha256', $target) && unlink($source)) {
                return true;
            }

            throw new RuntimeException('An existing private document conflicts with the public document.');
        }

        $directory = dirname($target);
        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('Could not create the private document directory.');
        }

        if (! rename($source, $target)) {
            throw new RuntimeException('Could not relocate the public document.');
        }

        return true;
    }

    public static function filename(Application $application): string
    {
        $version = $application->resume_version_id ? ResumeVersion::find($application->resume_version_id) : null;
        $name = $version && $version->path === $application->resume_path
            ? basename(str_replace('\\', '/', $version->original_name))
            : null;
        if ($name && ! preg_match('/[\x00-\x1F\x7F]/', $name)) {
            return $name;
        }

        $extension = strtolower(pathinfo($application->resume_path, PATHINFO_EXTENSION));

        return 'resume-'.$application->id.(in_array($extension, ['pdf', 'doc', 'docx', 'html'], true) ? '.'.$extension : '');
    }
}
