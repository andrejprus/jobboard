<?php

namespace App\Http\Requests\Applications;

use App\Data\Applications\ApplicationSubmission;
use App\Rules\Fields;
use App\Rules\Resumes\ValidResumeFile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

class SubmitApplicationRequest extends FormRequest
{
    use HasFluentRules;

    protected function prepareForValidation(): void
    {
        $keys = $this->headers->all('Idempotency-Key');
        $this->merge(['idempotency_key' => count($keys) > 1 ? $keys : ($keys[0] ?? null)]);

        $value = $this->input('cover_letter_document');
        if (! $this->isJson() && is_string($value)) {
            $document = json_decode($value, true, depth: 32);
            if (is_array($document)) {
                $this->merge(['cover_letter_document' => $document]);
            }
        }
    }

    public function rules(): array
    {
        $resume = FluentRule::file()->bail()->nullable()->prohibits('resume_id', 'resume_version_id', 'resume_file');
        if ($this->routeIs('audience.candidate.apply')) {
            $resume->max(10240)->rule(new ValidResumeFile);
        } else {
            $resume->mimes('pdf', 'doc', 'docx')->max(2048);
        }

        return [
            'job_id' => FluentRule::integer()->min(1)->in([(string) $this->route('id')]),
            'confirmation' => FluentRule::accepted()
                ->when(! $this->hasAny(['job_id', 'resume_id', 'resume_file', 'confirmation']), fn ($rule) => $rule->sometimes()),
            'resume' => $resume,
            'resume_file' => FluentRule::file()->bail()->nullable()->prohibits('resume', 'resume_id', 'resume_version_id')
                ->max(10240)->rule(new ValidResumeFile),
            'resume_id' => FluentRule::integer()->nullable()->prohibits('resume', 'resume_file')->min(1),
            'resume_version_id' => FluentRule::integer()
                ->nullable()
                ->prohibits('resume', 'resume_file')
                ->min(1),
            'screening_key' => FluentRule::string()
                ->nullable()
                ->rule('size:64'),
            'screening_answers' => FluentRule::array()
                ->nullable()
                ->max(10),
            'cover_letter' => FluentRule::string()
                ->nullable()
                ->max(ApplicationSubmission::COVER_LETTER_LIMIT),
            'cover_letter_document' => FluentRule::array(['type', 'content'])->nullable(),
            'idempotency_key' => Fields::text(128)->nullable()
                ->when($this->headers->has('Idempotency-Key'), fn ($rule) => $rule->required())
                ->rule('regex:/\A[A-Za-z0-9._:-]+\z/'),
        ];
    }

    /** @return array{path: string, name: string, field: string}|null */
    public function resumeSource(): ?array
    {
        $field = $this->validated('resume_file') === null ? 'resume' : 'resume_file';
        $upload = $this->validated($field);
        if ($upload === null) {
            return null;
        }

        $name = $field === 'resume_file' || $this->routeIs('audience.candidate.apply')
            ? Str::uuid().'.'.strtolower($upload->getClientOriginalExtension())
            : $upload->hashName();

        return ['path' => $upload->getPathname(), 'name' => $name, 'field' => $field];
    }
}
