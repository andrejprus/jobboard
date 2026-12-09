<?php

namespace App\Http\Requests\Candidate;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use JsonException;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;
use SanderMuller\FluentValidation\RuleSet;

abstract class ProfileEntryPayloadRequest extends FormRequest
{
    use HasFluentRules;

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
            'data_json' => FluentRule::string()->bail()->required()->max(50000)->rule('json'),
        ])->validate($this->only('data_json'));
        try {
            $fields = json_decode($validated['data_json'], true, depth: 32, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw ValidationException::withMessages([
                'data_json' => __('validation.json', ['attribute' => __('validation.attributes.data_json')]),
            ]);
        }
        abort_unless(is_array($fields) && ($fields === [] || ! array_is_list($fields)), 422, __('career_validation.invalid_entry_fields'));
        $this->merge(['data' => $fields]);
    }

    public function rules(): array
    {
        return ['data' => FluentRule::array()->required()->max(64)];
    }
}
