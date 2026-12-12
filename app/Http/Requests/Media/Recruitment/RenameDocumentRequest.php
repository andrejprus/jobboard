<?php

namespace App\Http\Requests\Media\Recruitment;

use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

class RenameDocumentRequest extends DocumentRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'name' => Fields::text(120)->required()->rule('regex:~^[^/\\\\\x00-\x1f\x7f]+$~uD'),
            'purpose' => FluentRule::field()->missing(),
            'file' => FluentRule::field()->missing(),
        ];
    }
}
