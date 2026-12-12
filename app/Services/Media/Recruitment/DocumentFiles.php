<?php

namespace App\Services\Media\Recruitment;

use App\Enums\Media\DocumentPurpose;
use App\Models\Media\RecruitmentDocument;
use App\Rules\Messaging\TabularAttachment;
use App\Rules\Resumes\ValidResumeFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class DocumentFiles
{
    public static function path(DocumentScope $scope, string $mime): string
    {
        return self::directory($scope).Str::uuid().'.'.DocumentContent::EXTENSIONS[$mime];
    }

    public static function belongsTo(DocumentScope $scope, RecruitmentDocument $document): bool
    {
        $extension = DocumentContent::EXTENSIONS[$document->mime] ?? null;

        return $extension !== null
            && ($document->mime === DocumentContent::PDF || ($document->sample_key !== null && $document->purpose === DocumentPurpose::Report))
            && $document->path === self::directory($scope).pathinfo($document->path, PATHINFO_FILENAME).'.'.$extension
            && Str::isUuid(pathinfo($document->path, PATHINFO_FILENAME));
    }

    public static function valid(DocumentScope $scope, RecruitmentDocument $document): bool
    {
        if (! self::belongsTo($scope, $document)) {
            return false;
        }
        $file = Storage::disk('local')->path($document->path);
        clearstatcache(true, $file);

        return is_file($file) && ! is_link($file)
            && realpath($file) === realpath(Storage::disk('local')->path('')).DIRECTORY_SEPARATOR.$document->path
            && $document->size_bytes > 0 && $document->size_bytes <= DocumentContent::KILOBYTES * 1024
            && filesize($file) === $document->size_bytes
            && hash_file('sha256', $file) === $document->sha256
            && self::validFormat($file, $document->mime);
    }

    private static function validFormat(string $file, string $mime): bool
    {
        if ($mime === DocumentContent::PDF) {
            return ValidResumeFile::isValidPdfFile($file);
        }
        $type = (new \finfo(FILEINFO_MIME_TYPE))->file($file);

        return match ($mime) {
            DocumentContent::XLSX => in_array($type, [DocumentContent::XLSX, 'application/zip'], true) && TabularAttachment::workbook($file),
            DocumentContent::CSV => in_array($type, [DocumentContent::CSV, 'text/plain'], true) && TabularAttachment::text($file, csv: true),
            DocumentContent::JSON => in_array($type, [DocumentContent::JSON, 'text/plain'], true)
                && json_validate((string) file_get_contents($file)),
            default => false,
        };
    }

    private static function directory(DocumentScope $scope): string
    {
        return 'recruitment-documents/'.$scope->companyId.'/'.$scope->subject->value.'/'.$scope->owner->getKey().'/';
    }
}
