<?php

namespace App\Data\Resumes;

use App\Enums\Resumes\ResumeTemplate;
use Illuminate\Http\UploadedFile;

final readonly class ResumeDocumentData
{
    private function __construct(public ?UploadedFile $file, public array $content, public ?ResumeTemplate $template) {}

    public static function fromValidated(array $data): self
    {
        return isset($data['file'])
            ? new self($data['file'], [], null)
            : new self(null, $data['content'], ResumeTemplate::from($data['template']));
    }
}
