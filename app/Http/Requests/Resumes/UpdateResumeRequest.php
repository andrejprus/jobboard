<?php

namespace App\Http\Requests\Resumes;

use App\Enums\Resumes\ResumeVisibility;
use App\Models\Resumes\Resume;
use App\Rules\Resumes\ResumeFields;
use App\Rules\Resumes\ResumeOccupation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class UpdateResumeRequest extends FormRequest
{
    use HasFluentRules;

    private Resume $ownedResume;

    public function authorize(): bool
    {
        if (! $this->user()?->can('resumes.own')) {
            return false;
        }

        $this->ownedResume = Resume::query()
            ->where('user_id', $this->user()->id)
            ->findOrFail((int) $this->route('id'));
        Gate::authorize('manage', $this->ownedResume);

        return true;
    }

    public function rules(): array
    {
        return [
            ...ResumeOccupation::rules(editable: false),
            'title' => ResumeFields::title()->sometimes()->required(),
            'language' => ResumeFields::catalogLanguage($this->ownedResume->language, requireKnown: true)->sometimes()->required(),
            'visibility' => ResumeFields::visibility()->sometimes()->required(),
            'is_primary' => FluentRule::boolean()->sometimes(),
            'is_default' => FluentRule::boolean()->sometimes(),
        ];
    }

    public function resume(): Resume
    {
        return $this->ownedResume;
    }

    /** @return array{title?: string, language?: string, visibility?: ResumeVisibility, is_primary?: bool, is_default?: bool} */
    public function changes(): array
    {
        $changes = $this->validated();
        if (isset($changes['visibility'])) {
            $changes['visibility'] = ResumeVisibility::from($changes['visibility'])->canonical();
        }

        return $changes;
    }
}
