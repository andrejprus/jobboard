<?php

namespace App\Http\Requests\CandidateProfiles;

use App\Data\CandidateProfiles\ProfileEntryChanges;
use App\Models\CandidateProfiles\ProfileEntry;
use App\Rules\CandidateProfiles\ProfileSchema;
use App\Support\CandidateProfiles\ProfileInput;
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
        return ['data' => FluentRule::array()->required()->max(64)];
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
            if ($entry !== null && $type === 'skill' && (int) ($stored['skill_id'] ?? 0) === (int) ($changes['skill_id'] ?? $stored['skill_id'] ?? 0)) {
                $rules['skill_id'] = FluentRule::integer()->required()->exists('skills', 'id');
            }

            try {
                $fields = RuleSet::from($rules)->validate(array_replace($stored, $changes));
                $this->changes = new ProfileEntryChanges(array_intersect_key($fields, $changes), array_keys($rules));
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
