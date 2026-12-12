<?php

namespace App\Http\Requests\Resumes;

use App\Data\Resumes\ResumeDocumentData;
use App\Enums\Resumes\ResumeTemplate;
use App\Rules\Fields;
use App\Rules\Resumes\ResumeFields;
use App\Rules\Resumes\ResumeOccupation;
use App\Rules\Resumes\ValidResumeFile;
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

    protected function prepareForValidation(): void
    {
        $keys = $this->headers->all('Idempotency-Key');
        $this->merge(['idempotency_key' => count($keys) > 1 ? $keys : ($keys[0] ?? null)]);
    }

    public function rules(): array
    {
        return [
            ...$this->metadata(),
            ...ResumeOccupation::rules(),
            'file' => FluentRule::file()->bail()->requiredWithout('content')->prohibits('content')
                ->max(10240)->rule(new ValidResumeFile),
            'content' => ResumeFields::content()->requiredWithout('file'),
            'template' => FluentRule::enum(ResumeTemplate::class)->requiredWith('content'),
            'idempotency_key' => Fields::text(128)->nullable()
                ->when($this->headers->has('Idempotency-Key'), fn ($rule) => $rule->required())
                ->rule('regex:/\A[A-Za-z0-9._:-]+\z/'),
        ];
    }

    public function document(): ResumeDocumentData
    {
        return ResumeDocumentData::fromValidated($this->validated());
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
