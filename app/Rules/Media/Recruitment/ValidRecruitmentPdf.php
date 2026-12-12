<?php

namespace App\Rules\Media\Recruitment;

use App\Rules\Resumes\ValidResumeFile;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

final class ValidRecruitmentPdf implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || ! $value->isValid() || ! ValidResumeFile::isValidPdfFile($value->path())) {
            $fail('validation.mimes')->translate(['values' => 'PDF']);
        }
    }
}
