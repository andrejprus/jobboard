<?php

namespace App\Http\Requests\CandidateProfiles;

use App\Models\Settings\PlatformSetting;
use App\Rules\CandidateProfiles\ProfileSchema;
use App\Rules\CandidateProfiles\ProfileTaxonomy;
use App\Rules\Fields;
use App\Rules\Identity\SupportedLocale;
use App\Services\ContentManagement\RichTextDocument;
use App\Support\CandidateProfiles\ProfileInput;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use SanderMuller\FluentValidation\HasFluentRules;

class UpdateProfileRequest extends FormRequest
{
    use HasFluentRules;

    private bool $strictLocale = false;

    public function authorize(): bool
    {
        return $this->user()->can('profile.own');
    }

    protected function prepareForValidation(): void
    {
        $this->strictLocale = $this->exists('preferred_locale');
        $this->replace(ProfileInput::profile($this->all()));
    }

    public function rules(): array
    {
        $rules = ProfileSchema::profileRules($this->exists('headline')
            ? PlatformSetting::candidateHeadlineMax()
            : PlatformSetting::CANDIDATE_HEADLINE_MAX);
        if ($this->strictLocale) {
            $rules['locale'] = Fields::text(SupportedLocale::MAX_LENGTH)->nullable()->bail()->rule(SupportedLocale::rule());
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (\Illuminate\Validation\Validator $validator): void {
            foreach (ProfileTaxonomy::catalogErrors($validator->getData(), ProfileSchema::PROFILE_CATALOGS, $validator) as $key => $message) {
                $validator->errors()->add($key, $message);
            }
            $references = ProfileSchema::PROFESSIONAL_REFERENCES;
            if ($validator->errors()->isNotEmpty() || array_intersect_key($validator->getData(), $references) === []) {
                return;
            }

            $stored = $this->user()->careerProfile()->value('data') ?? [];
            foreach (ProfileTaxonomy::referenceErrors($validator->validated(), $references, $stored, $validator) as $key => $message) {
                $validator->errors()->add($key, $message);
            }
        }];
    }

    public function changes(): array
    {
        try {
            $fields = $this->validated();
            if (isset($fields['industry_ids'])) {
                $fields['industry_ids'] = array_map(intval(...), $fields['industry_ids']);
            }

            return RichTextDocument::withPlainFields($fields, ProfileSchema::PROFILE_NARRATIVE_LIMITS);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(ProfileInput::profileErrors($exception->errors()));
        }
    }

    public function preferredLocale(): ?string
    {
        return $this->strictLocale ? $this->validated('locale') : null;
    }

    protected function failedValidation(Validator $validator): never
    {
        throw ValidationException::withMessages(ProfileInput::profileErrors($validator->errors()->toArray()));
    }
}
