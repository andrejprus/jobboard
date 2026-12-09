<?php

namespace App\Http\Requests\Geography;

use App\Models\Geography\Country;
use App\Rules\Fields;
use App\Rules\Geography\ValidCountryCode;
use App\Rules\Geography\ValidLocationHierarchy;
use App\Rules\ValidCurrencyCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

abstract class SaveGeographyRequest extends FormRequest
{
    use HasFluentRules;

    protected const bool CREATE = false;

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
        $create = static::CREATE;
        $presence = fn ($rule) => $rule->required()->when(! $create, fn ($field) => $field->sometimes());

        return [
            'locale' => FluentRule::string()->nullable()->regex(Fields::LOCALE_PATTERN),
            'name' => $presence(Fields::text(255)),
            'native_name' => FluentRule::string()
                ->nullable()
                ->max(255),
            'labels' => FluentRule::array()
                ->sometimes()
                ->max(40),
            'labels.*' => FluentRule::string()
                ->required()
                ->max(255),
            'alternate_names' => FluentRule::list()
                ->sometimes()
                ->max(100),
            'alternate_names.*' => FluentRule::string()
                ->required()
                ->max(255),
            'description' => FluentRule::string()
                ->nullable()
                ->max(2000),
            'is_active' => FluentRule::boolean()
                ->sometimes(),
            'sort_order' => FluentRule::integer()
                ->sometimes()
                ->min(0)
                ->max(100000),
            ...match ($kind) {
                'countries' => [
                    'code' => $create ? Fields::countryCode()->required()->bail()->rule(new ValidCountryCode)->unique('countries', 'code') : ['prohibited'],
                    'code_alpha3' => ['nullable', 'regex:/^[A-Z]{3}$/D',
                        Rule::unique('countries', 'code_alpha3')->ignore((int) $this->route('entry')),
                        Rule::prohibitedIf($this->input('code') === 'XK' || $this->route('entry') &&
                            Country::query()->whereKey((int) $this->route('entry'))->where('code', 'XK')->exists())],
                    'currency_code' => FluentRule::field()->nullable()->rule(new ValidCurrencyCode),
                    'phone_code' => ['nullable', 'regex:/^\+?[0-9][0-9 -]{0,20}$/D'],
                    'allows_direct_cities' => FluentRule::boolean()->sometimes(),
                ],
                'regions' => [
                    'country_id' => $presence(Fields::id()),
                    'code' => $create ? ['required', 'regex:/^[A-Z0-9][A-Z0-9_.-]{0,79}$/D'] : ['prohibited'],
                    'type' => $presence(FluentRule::string()->regex('/^[a-z][a-z_]{0,39}$/D')),
                ],
                'cities' => [
                    'country_id' => $presence(Fields::id()),
                    'region_id' => Fields::id()->nullable(),
                    'type' => $presence(FluentRule::string()->regex('/^[a-z][a-z_]{0,39}$/D')),
                    'is_capital' => FluentRule::boolean()->sometimes(),
                    'is_regional_capital' => FluentRule::boolean()->sometimes(),
                    ...ValidLocationHierarchy::metadataRules(),
                ],
                default => [],
            },
        ];
    }

    public function placeData(): array
    {
        return $this->safe()->except('locale');
    }

    public function locale(): string
    {
        return $this->validated('locale') ?? app()->getLocale();
    }

    public function after(): array
    {
        return [static function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach (array_keys($validator->validated()['labels'] ?? []) as $code) {
                if (! preg_match(Fields::LOCALE_PATTERN, (string) $code)) {
                    $validator->errors()->add('labels', __('geography.language_code'));
                }
            }
        }];
    }
}
