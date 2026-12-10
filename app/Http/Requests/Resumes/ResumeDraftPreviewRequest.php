<?php

namespace App\Http\Requests\Resumes;

use App\Enums\Resumes\ResumeTemplate;
use App\Rules\Resumes\ResumeFields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class ResumeDraftPreviewRequest extends FormRequest
{
    use HasFluentRules;

    public function authorize(): bool
    {
        return $this->user()?->can('resumes.own') ?? false;
    }

    public function rules(): array
    {
        return [
            'language' => ResumeFields::catalogLanguage(requireKnown: true)->required(),
            'template' => FluentRule::enum(ResumeTemplate::class)->required(),
            'content' => ResumeFields::content()->required(),
        ];
    }
}
