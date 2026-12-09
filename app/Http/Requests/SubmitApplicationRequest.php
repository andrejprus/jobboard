<?php

namespace App\Http\Requests;

use App\Support\Candidates\ResumeUpload;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

class SubmitApplicationRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        $resume = FluentRule::file()->bail()->nullable()->prohibits('resume_version_id');
        if ($this->routeIs('audience.candidate.apply')) {
            $resume->max(10240)->rule(new ResumeUpload);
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
}
