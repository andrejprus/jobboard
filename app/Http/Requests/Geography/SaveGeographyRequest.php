<?php

namespace App\Http\Requests\Geography;

use App\Rules\ValidLocationHierarchy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class SaveGeographyRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['code', 'code_alpha3', 'currency_code'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => strtoupper(trim($this->input($field)))]);
            }
        }
    }

    public function rules(): array
    {
        $kind = $this->route('kind');
        $create = $this->route('entry') === null;
        $presence = $create ? 'required' : 'sometimes';

        return [
            'name' => [$presence, 'required', 'string', 'max:255'],
            'native_name' => ['nullable', 'string', 'max:255'],
            'labels' => ['sometimes', 'array', 'max:40'],
            'labels.*' => ['required', 'string', 'max:255'],
            'alternate_names' => ['sometimes', 'array', 'list', 'max:100'],
            'alternate_names.*' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            ...match ($kind) {
                'countries' => [
                    'code' => $create ? ['required', 'regex:/^[A-Z]{2}$/D', Rule::unique('countries', 'code')] : ['prohibited'],
                    'code_alpha3' => ['nullable', 'regex:/^[A-Z]{3}$/D',
                        Rule::unique('countries', 'code_alpha3')->ignore((int) $this->route('entry')),
                        Rule::prohibitedIf($this->input('code') === 'XK' || $this->route('entry') &&
                            \App\Models\Country::query()->whereKey((int) $this->route('entry'))->where('code', 'XK')->exists())],
                    'currency_code' => ['nullable', 'regex:/^[A-Z]{3}$/D'],
                    'phone_code' => ['nullable', 'regex:/^\+?[0-9][0-9 -]{0,20}$/D'],
                    'allows_direct_cities' => ['sometimes', 'boolean'],
                ],
                'regions' => [
                    'country_id' => [$presence, 'required', 'integer', 'min:1'],
                    'code' => $create ? ['required', 'regex:/^[A-Z0-9][A-Z0-9_.-]{0,79}$/D'] : ['prohibited'],
                    'type' => [$presence, 'required', 'regex:/^[a-z][a-z_]{0,39}$/D'],
                ],
                'cities' => [
                    'country_id' => [$presence, 'required', 'integer', 'min:1'],
                    'region_id' => ['nullable', 'integer', 'min:1'],
                    'type' => [$presence, 'required', 'regex:/^[a-z][a-z_]{0,39}$/D'],
                    'is_capital' => ['sometimes', 'boolean'],
                    'is_regional_capital' => ['sometimes', 'boolean'],
                    ...ValidLocationHierarchy::metadataRules(),
                ],
                default => [],
            },
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach (array_keys((array) $this->input('labels', [])) as $code) {
                if (! preg_match('/^[a-z]{2,3}(?:-[a-zA-Z]{2,4})?$/D', (string) $code)) {
                    $validator->errors()->add('labels', __('geography.language_code'));
                }
            }
        }];
    }
}
