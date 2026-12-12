<?php

namespace App\Http\Requests\Media\Recruitment;

use App\Enums\Media\DocumentPurpose;
use App\Rules\Media\Recruitment\ValidRecruitmentPdf;
use App\Services\Media\Recruitment\DocumentContent;
use SanderMuller\FluentValidation\FluentRule;

final class StoreDocumentRequest extends RenameDocumentRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'purpose' => FluentRule::enum(DocumentPurpose::class)->required(),
            'file' => FluentRule::file()->bail()->required()->max(DocumentContent::KILOBYTES)
                ->extensions('pdf')->mimes('pdf')->rule(new ValidRecruitmentPdf),
        ];
    }

    public function content(): DocumentContent
    {
        return new DocumentContent(DocumentPurpose::from($this->validated('purpose')), $this->validated('name'), $this->validated('file')->get());
    }
}
