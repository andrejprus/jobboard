<?php

namespace App\Services\Applications;

use App\Models\Applications\Application;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class ApplicationDocuments
{
    public static function isResumePath(string $path): bool
    {
        return str_starts_with($path, 'resumes/')
            && ! str_contains($path, '\\')
            && ! preg_match('/[\x00-\x1F\x7F]/', $path)
            && array_intersect(['', '.', '..'], explode('/', $path)) === [];
    }

    public static function canonicalLegacyPath(string $reference): ?string
    {
        $relative = preg_replace('~^/?storage/(?=resumes/)~', '', $reference);

        return is_string($relative) && self::isResumePath($relative) ? $relative : null;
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

    /** @param array{path: string, name: string} $upload */
    public static function fingerprint(array $upload): string
    {
        $checksum = is_readable($upload['path']) ? hash_file('sha256', $upload['path']) : false;
        abort_unless(is_string($checksum), 503, __('jobboard_messages.resume_store_failed'));

        return hash('sha256', strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION))."\0".$checksum);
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
    public static function relocate(string $path, bool $dryRun = false): bool
    {
        if (! self::isResumePath($path)) {
            return false;
        }

        $public = Storage::disk('public');
        $private = Storage::disk('local');
        $source = $public->path($path);
        $target = $private->path($path);

        if (is_link($source) || is_link($target)) {
            throw new RuntimeException(__('runtime.application_documents.symbolic_link'));
        }
        if (! is_file($source)) {
            return is_file($target);
        }

        if (is_file($target)) {
            $checksum = hash_file('sha256', $source);
            if (is_string($checksum) && $checksum === hash_file('sha256', $target) && ($dryRun || unlink($source))) {
                return true;
            }

            throw new RuntimeException(__('runtime.application_documents.file_conflict'));
        }

        if ($dryRun) {
            return true;
        }
        $directory = dirname($target);
        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException(__('runtime.application_documents.could_not_create_directory'));
        }

        if (! rename($source, $target)) {
            throw new RuntimeException(__('runtime.application_documents.could_not_relocate'));
        }

        return true;
    }

    public static function filename(Application $application): string
    {
        $version = $application->resume_version_id ? $application->resumeVersion()->first() : null;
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
