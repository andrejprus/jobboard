<?php

namespace App\Support\Cabinets;

use App\Models\Application;
use App\Models\Candidate\ResumeVersion;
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
