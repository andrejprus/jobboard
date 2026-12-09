<?php

namespace App\Http\Requests\Candidate;

use App\Support\Candidates\ResumeUpload;
use App\Validation\Career\ResumeFields;
use App\Validation\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

class ResumeDocumentRequest extends FormRequest
{
    use HasFluentRules;

    public function authorize(): bool
    {
        return $this->user()?->can('resumes.own') ?? false;
    }

    public function rules(): array
    {
        $content = [
            'name' => Fields::text(150)->requiredWith('content'),
            'headline' => Fields::text(150)->nullable(),
            'summary' => Fields::text(4000)->nullable(),
            'experience' => Fields::text(10000)->nullable(),
            'education' => Fields::text(6000)->nullable(),
            'skills' => Fields::text(4000)->nullable(),
            'contacts' => Fields::text(2000)->nullable(),
        ];

        return [
            ...$this->metadata(),
            'file' => FluentRule::file()->bail()->requiredWithout('content')->prohibits('content')
                ->max(10240)->rule(new ResumeUpload),
            'content' => FluentRule::array(array_keys($content))->requiredWithout('file')->children($content),
            'template' => FluentRule::field()->requiredWith('content')->in(['classic', 'modern', 'compact']),
        ];
    }

    protected function metadata(): array
    {
        return [
            'title' => ResumeFields::title()->prohibited(),
            'language' => ResumeFields::language()->prohibited(),
            'visibility' => ResumeFields::visibility()->prohibited(),
            'is_default' => FluentRule::boolean()->prohibited(),
        ];
    }
}
