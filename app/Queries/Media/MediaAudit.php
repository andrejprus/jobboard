<?php

namespace App\Queries\Media;

use App\Models\Avatars\AvatarAsset;
use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\Companies\CompanyProfile;
use App\Models\Geography\City;
use App\Models\JobCategories\Category;
use App\Models\Jobs\JobListing;
use App\Models\Localization\ManagedLocale;
use App\Models\Media\MediaAsset;
use App\Models\Media\MediaAttachment;
use App\Models\Messaging\MessageAttachment;
use App\Models\Resumes\ResumeVersion;
use App\Models\Verification\CompanyVerificationDocument;
use App\Rules\Messaging\TabularAttachment;
use App\Rules\Resumes\ValidResumeFile;
use App\Services\Companies\CompanyMedia;
use App\Support\Media\StudioMedia;
use Illuminate\Support\Facades\Storage;

final class MediaAudit
{
    /** @return array<string, mixed> */
    public function inspect(): array
    {
        $summary = [
            'manifest' => count(StudioMedia::entries()),
            'manifest_issues' => StudioMedia::check(),
            'counts' => [], 'missing' => [], 'invalid' => [], 'non_private' => [],
            'duplicate_bytes' => [], 'optimization_candidates' => [],
        ];
        $seen = [];
        $local = Storage::disk('local');
        $public = Storage::disk('public');
        foreach ($this->files() as [$group, $id, $path, $mime, $size, $checksum]) {
            $summary['counts'][$group] = ($summary['counts'][$group] ?? 0) + 1;
            $reference = ['type' => $group, 'id' => $id];

            if ($path === '' || ! $local->exists($path)) {
                $summary['missing'][] = $reference;

                continue;
            }

            $absolute = $local->path($path);
            $bytes = filesize($absolute);
            $hash = hash_file('sha256', $absolute);
            if ($bytes === false || $bytes < 1 || ($size !== null && $size !== $bytes)
                || ($checksum !== null && $checksum !== $hash) || ! self::format($absolute, $mime)) {
                $summary['invalid'][] = $reference;

                continue;
            }

            if (in_array($group, ['resume', 'message', 'certificate', 'portfolio', 'company_verification'], true) && $public->exists($path)) {
                $summary['non_private'][] = $reference;
            }

            if ($hash !== false) {
                if (isset($seen[$hash])) {
                    $summary['duplicate_bytes'][$hash] = ($summary['duplicate_bytes'][$hash] ?? 1) + 1;
                }
                $seen[$hash] = true;
            }

            if (str_starts_with($mime, 'image/') && $bytes > 750 * 1024) {
                $summary['optimization_candidates'][] = $reference + ['bytes' => $bytes];
            }
        }

        $summary['relationships'] = [
            'city_covers' => City::query()->whereHas('coverImage.asset')->count(),
            'job_covers' => JobListing::query()->whereHas('coverImage.asset')->count(),
            'category_covers' => Category::query()->whereHas('coverImage.asset')->count(),
            'missing_category_covers' => Category::query()->visibleForDiscovery()->whereDoesntHave('coverImage')->count(),
            'orphans' => MediaAttachment::query()->whereDoesntHaveMorph('attachable', [JobListing::class, Category::class, City::class])->count(),
        ];
        $locales = ManagedLocale::query()->where('active', true)->orderBy('code')->pluck('code')->all();
        $summary['translation_gaps'] = [];
        foreach (MediaAsset::query()->whereNotNull('alt_text')->lazyById(100) as $asset) {
            if ($asset->alt_text === []) {
                continue;
            }
            $missingLocales = array_values(array_filter($locales, fn (string $code): bool => blank($asset->alt_text[$code] ?? null)));
            if ($missingLocales !== []) {
                $summary['translation_gaps'][] = ['id' => $asset->id, 'locales' => $missingLocales];
            }
        }

        return $summary;
    }

    /** @return iterable<array{string, int|string, string, string, ?int, ?string}> */
    private function files(): iterable
    {
        foreach (MediaAsset::query()->lazyById(100) as $asset) {
            yield ['public_image', $asset->id, $asset->path, $asset->mime, $asset->size_bytes, $asset->sha256];
        }
        foreach (AvatarAsset::query()->lazyById(100) as $asset) {
            yield ['avatar', $asset->id, $asset->path, $asset->mime, null, $asset->sha256];
        }
        foreach (CompanyProfile::query()->whereNotNull('media')->lazyById(100, column: 'company_id') as $profile) {
            foreach ($profile->media ?? [] as $file => $type) {
                yield ['company_'.$type, $profile->company_id, CompanyMedia::path($profile->company_id, $file),
                    CompanyMedia::MIME_TYPES[pathinfo($file, PATHINFO_EXTENSION)] ?? '', null, null];
            }
        }
        foreach (ResumeVersion::query()->lazyById(100) as $version) {
            $mime = match ($version->format->value) {
                'pdf' => 'application/pdf', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'html' => 'text/html', default => '',
            };
            yield ['resume', $version->id, $version->path, $mime, $version->size_bytes, null];
        }
        foreach (MessageAttachment::query()->lazyById(100) as $file) {
            yield ['message', $file->id, $file->storage_path, $file->mime, $file->size_bytes, null];
        }
        foreach (CompanyVerificationDocument::query()->lazyById(100) as $file) {
            yield ['company_verification', $file->id, $file->path, $file->mime_type, $file->size_bytes, null];
        }
        foreach (ProfileEntry::query()->whereIn('type', ['portfolio', 'certificate'])->lazyById(100) as $entry) {
            foreach ($entry->data['attachment_files'] ?? [] as $asset) {
                yield ['portfolio', $entry->id, $asset['path'], $asset['mime'], $asset['size_bytes'] ?? null, null];
            }
            if (isset($entry->data['document_path'])) {
                $path = $entry->data['document_path'];
                $document = match (pathinfo($path, PATHINFO_EXTENSION)) {
                    'pdf' => 'application/pdf', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                    default => '',
                };
                yield ['certificate', $entry->id, $path, $document, null, null];
            }
        }
    }

    private static function format(string $path, string $mime): bool
    {
        if (str_starts_with($mime, 'image/')) {
            $size = @getimagesize($path);
            if ($size === false || $size['mime'] !== $mime || $size[0] * $size[1] > 64_000_000) {
                return false;
            }

            return match ($mime) {
                'image/jpeg' => @imagecreatefromjpeg($path) !== false,
                'image/png' => @imagecreatefrompng($path) !== false,
                'image/webp' => @imagecreatefromwebp($path) !== false,
                default => false,
            };
        }

        return match ($mime) {
            'application/pdf' => ValidResumeFile::isValidPdfFile($path),
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ValidResumeFile::docxText($path) !== null,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => TabularAttachment::workbook($path),
            'text/csv' => TabularAttachment::text($path, csv: true),
            'text/plain' => TabularAttachment::text($path, csv: false),
            'text/html' => str_starts_with(strtolower(file_get_contents($path, length: 15) ?: ''), '<!doctype html>'),
            default => $mime !== '' && (new \finfo(FILEINFO_MIME_TYPE))->file($path) === $mime,
        };
    }
}
