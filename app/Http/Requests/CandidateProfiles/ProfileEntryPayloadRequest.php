<?php

namespace App\Http\Requests\CandidateProfiles;

use App\Data\CandidateProfiles\ProfileEntryChanges;
use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\Skills\Skill;
use App\Rules\CandidateProfiles\ProfileSchema;
use App\Rules\CandidateProfiles\ProfileTaxonomy;
use App\Rules\JobCategories\OccupationPath;
use App\Rules\Resumes\ResumeFields;
use App\Services\ContentManagement\RichTextDocument;
use App\Support\CandidateProfiles\ProfileInput;
use App\Support\CandidateProfiles\WorkAchievements;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use JsonException;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;
use SanderMuller\FluentValidation\RuleSet;

abstract class ProfileEntryPayloadRequest extends FormRequest
{
    use HasFluentRules;

    private ProfileEntryChanges $changes;

    public function authorize(): bool
    {
        return $this->user()?->can('profile.own') ?? false;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->exists('data_json')) {
            return;
        }

        $validated = RuleSet::from([
            'data_json' => FluentRule::string()->bail()->required()->max(50000),
        ])->validate($this->only('data_json'));
        try {
            $fields = json_decode($validated['data_json'], true, depth: 32, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages([
                'data_json' => __('validation.json', ['attribute' => __('validation.attributes.data_json')]),
            ]);
        }
        if (! is_array($fields) || ! str_starts_with(ltrim($validated['data_json']), '{')) {
            throw ValidationException::withMessages(['data_json' => __('career_validation.invalid_entry_fields')]);
        }
        $this->merge(['data' => $fields]);
    }

    public function rules(): array
    {
        return ['data' => FluentRule::array()->required()];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $input = $validator->validated();
            $entry = $this->existingEntry();
            $type = $entry->type ?? $input['type'];
            $stored = $entry->data ?? [];
            $changes = ProfileInput::entry($type, $input['data']);
            $rules = ProfileSchema::entryRules($type);
            if ($entry !== null && $type === 'work' && empty($stored['starts_at']) && ! array_key_exists('starts_at', $changes)) {
                $rules['starts_at'] = FluentRule::date()->nullable()->format('Y-m-d');
            }
            if ($type === 'work' && isset($stored['job_type_id'])) {
                $jobType = array_key_exists('job_type_id', $changes) ? $changes['job_type_id'] : $stored['job_type_id'];
                if ((is_int($jobType) || is_string($jobType)) && (string) $jobType === (string) $stored['job_type_id']) {
                    $rules['job_type_id'] = FluentRule::integer()->nullable();
                }
            }
            if ($entry !== null && $type === 'skill' && (int) ($stored['skill_id'] ?? 0) === (int) ($changes['skill_id'] ?? $stored['skill_id'] ?? 0)) {
                $rules['skill_id'] = FluentRule::integer()->required()->exists(Skill::class, 'id');
            }
            if ($type === 'education') {
                $rules['locale'] = ResumeFields::catalogLanguage($stored['locale'] ?? null)->nullable();
            }

            try {
                $fields = RuleSet::from($rules)->validate(array_replace($stored, $changes));
                $errors = ProfileTaxonomy::referenceErrors($fields, ProfileSchema::ENTRY_REFERENCES[$type] ?? [], $stored, $validator);
                if ($errors !== []) {
                    throw ValidationException::withMessages($errors);
                }
                $changed = array_intersect_key($fields, $changes);
                if ($type === 'certificate' && isset($changed['certification_id'])) {
                    $changed['certification_id'] = (int) $changed['certification_id'];
                }
                if ($type === 'work') {
                    $changed = OccupationPath::codes($changed, $stored);
                }
                if ($type === 'work' && array_key_exists('achievement_items', $changed)) {
                    $changed['achievements_document'] = WorkAchievements::document($changed['achievement_items'] ?? []);
                    $changed['achievements'] = null;
                    unset($changed['achievement_items']);
                }
                $changed = RichTextDocument::withPlainFields($changed, ProfileSchema::ENTRY_NARRATIVE_LIMITS[$type] ?? []);
                $this->changes = new ProfileEntryChanges($changed, ProfileSchema::fieldNames($rules));
            } catch (ValidationException $exception) {
                throw ProfileInput::entryErrors($type, $exception->errors());
            }
        }];
    }

    public function changes(): ProfileEntryChanges
    {
        return $this->changes;
    }

    protected function existingEntry(): ?ProfileEntry
    {
        return null;
    }
}
