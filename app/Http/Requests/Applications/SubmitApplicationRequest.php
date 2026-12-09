<?php

namespace App\Http\Requests\Applications;

use App\Rules\Resumes\ValidResumeFile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

class SubmitApplicationRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        $resume = FluentRule::file()->bail()->nullable()->prohibits('resume_version_id');
        if ($this->routeIs('audience.candidate.apply')) {
            $resume->max(10240)->rule(new ValidResumeFile);
        } else {
            $resume->mimes('pdf', 'doc', 'docx')->max(2048);
        }

        return [
            'resume' => $resume,
            'resume_version_id' => FluentRule::integer()
                ->nullable()
                ->prohibits('resume')
                ->min(1),
            'screening_key' => FluentRule::string()
                ->nullable()
                ->rule('size:64'),
            'screening_answers' => FluentRule::array()
                ->nullable()
                ->max(10),
            'cover_letter' => FluentRule::string()
                ->nullable()
                ->max(10000),
        ];
    }

    /** @return array{path: string, name: string}|null */
    public function resumeSource(): ?array
    {
        $upload = $this->validated('resume');
        if ($upload === null) {
            return null;
        }

        $name = $this->routeIs('audience.candidate.apply')
            ? Str::uuid().'.'.strtolower($upload->getClientOriginalExtension())
            : $upload->hashName();

        return ['path' => $upload->getPathname(), 'name' => $name];
    }
}
