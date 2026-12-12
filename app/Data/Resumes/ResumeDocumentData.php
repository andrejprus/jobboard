<?php

namespace App\Data\Resumes;

use App\Enums\Resumes\ResumeTemplate;
use App\Rules\Resumes\ResumeOccupation;
use Illuminate\Http\UploadedFile;

final readonly class ResumeDocumentData
{
    private function __construct(public ?UploadedFile $file, public array $content, public ?ResumeTemplate $template) {}

    public static function fromValidated(array $data): self
    {
        $codes = ResumeOccupation::only($data);

        return isset($data['file'])
            ? new self($data['file'], $codes, null)
            : new self(null, $data['content'] + $codes, ResumeTemplate::from($data['template']));
    }

    public function withOccupation(array $codes): self
    {
        return new self($this->file, array_diff_key($this->content, ResumeOccupation::KINDS) + $codes, $this->template);
    }
}
