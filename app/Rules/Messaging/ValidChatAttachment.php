<?php

namespace App\Rules\Messaging;

use App\Rules\Resumes\ValidResumeFile;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

final class ValidChatAttachment implements ValidationRule
{
    public const MIME = [
        'pdf' => 'application/pdf',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'csv' => 'text/csv',
        'txt' => 'text/plain',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    public const MAX_KIBIBYTES = 10240;

    private const MAX_IMAGE_PIXELS = 24000000;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid()) {
            $fail(__('jobboard_validation.readable_attachment'));

            return;
        }

        $extension = self::extension($value->getClientOriginalExtension());
        if (in_array($extension, ['pdf', 'docx'], true)) {
            (new ValidResumeFile)->validate($attribute, $value, $fail);

            return;
        }

        if (in_array($extension, ['csv', 'txt', 'xlsx'], true)) {
            $valid = match ($extension) {
                'csv', 'txt' => in_array($value->getMimeType(), ['text/plain', 'text/csv', 'application/csv'], true)
                    && TabularAttachment::text($value->path(), $extension === 'csv'),
                'xlsx' => in_array($value->getMimeType(), [self::MIME['xlsx'], 'application/zip'], true)
                    && TabularAttachment::workbook($value->path()),
            };
            if (! $valid) {
                $fail(__('jobboard_validation.attachment_extension'));
            }

            return;
        }

        if (! in_array($extension, ['jpg', 'png', 'webp'], true) || ! self::validImage($value, $extension)) {
            $fail(__('jobboard_validation.attachment_extension'));
        }
    }

    public static function extension(string $originalExtension): string
    {
        $extension = strtolower($originalExtension);

        return $extension === 'jpeg' ? 'jpg' : $extension;
    }

    private static function validImage(UploadedFile $file, string $extension): bool
    {
        $bytes = file_get_contents($file->path());
        if (! is_string($bytes) || (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== self::MIME[$extension]) {
            return false;
        }
        $size = @getimagesizefromstring($bytes);
        if ($size === false || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > self::MAX_IMAGE_PIXELS) {
            return false;
        }
        $valid = match ($extension) {
            'jpg' => self::jpeg($bytes),
            'png' => self::png($bytes),
            'webp' => self::webp($bytes),
            default => false,
        };
        if (! $valid) {
            return false;
        }
        if (! function_exists('imagecreatefromstring')) {
            return true;
        }
        $image = @imagecreatefromstring($bytes);

        return $image !== false;
    }

    private static function jpeg(string $bytes): bool
    {
        if (! str_starts_with($bytes, "\xFF\xD8")) {
            return false;
        }
        $length = strlen($bytes);
        $scan = false;
        for ($offset = 2; $offset < $length;) {
            if ($scan) {
                $next = strpos($bytes, "\xFF", $offset);
                if ($next === false) {
                    return false;
                }
                $offset = $next;
            }
            if ($bytes[$offset++] !== "\xFF") {
                return false;
            }
            while ($offset < $length && $bytes[$offset] === "\xFF") {
                $offset++;
            }
            if ($offset >= $length) {
                return false;
            }
            $marker = ord($bytes[$offset++]);
            if ($marker === 0xD9) {
                return $offset === $length;
            }
            if ($scan && ($marker === 0 || ($marker >= 0xD0 && $marker <= 0xD7))) {
                continue;
            }
            if ($marker === 0xD8 || $marker === 0 || $offset + 2 > $length) {
                return false;
            }
            $segment = unpack('n', $bytes, $offset)[1];
            if ($segment < 2 || $offset + $segment > $length) {
                return false;
            }
            $offset += $segment;
            $scan = $marker === 0xDA;
        }

        return false;
    }

    private static function png(string $bytes): bool
    {
        if (! str_starts_with($bytes, "\x89PNG\r\n\x1A\n")) {
            return false;
        }
        $length = strlen($bytes);
        $imageData = false;
        $first = true;

        for ($offset = 8, $chunks = 0; $offset + 12 <= $length && $chunks < 4096; $chunks++) {
            $size = unpack('N', $bytes, $offset)[1];
            $type = substr($bytes, $offset + 4, 4);
            $end = $offset + 12 + $size;
            if ($end > $length || ! preg_match('/^[A-Za-z]{4}$/D', $type)
                || ($first && ($type !== 'IHDR' || $size !== 13))
                || (! $first && $type === 'IHDR')
                || ! hash_equals(substr($bytes, $end - 4, 4), hash('crc32b', substr($bytes, $offset + 4, 4 + $size), true))) {
                return false;
            }
            if ($type === 'IEND') {
                return $size === 0 && $end === $length && $imageData;
            }
            $first = false;
            $imageData = $imageData || ($type === 'IDAT' && $size > 0);
            $offset = $end;
        }

        return false;
    }

    private static function webp(string $bytes): bool
    {
        $length = strlen($bytes);
        if ($length < 20 || ! str_starts_with($bytes, 'RIFF') || substr($bytes, 8, 4) !== 'WEBP'
            || unpack('V', $bytes, 4)[1] + 8 !== $length) {
            return false;
        }

        $imageData = 0;
        for ($offset = 12; $offset + 8 <= $length;) {
            $type = substr($bytes, $offset, 4);
            $size = unpack('V', $bytes, $offset + 4)[1];
            $offset += 8 + $size + ($size % 2);
            if ($offset > $length || in_array($type, ['ANIM', 'ANMF'], true) || ($size % 2 && $bytes[$offset - 1] !== "\0")) {
                return false;
            }
            if (in_array($type, ['VP8 ', 'VP8L'], true)) {
                $imageData++;
            }
        }

        return $offset === $length && $imageData === 1;
    }
}
