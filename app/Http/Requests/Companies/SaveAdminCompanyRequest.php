<?php

namespace App\Http\Requests\Companies;

use App\Models\Users\User;
use App\Rules\Companies\CompanyFields;
use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class SaveAdminCompanyRequest extends FormRequest
{
    use HasFluentRules;

    protected function prepareForValidation(): void
    {
        $keys = $this->isMethod('post') ? $this->headers->all('Idempotency-Key') : [];
        $this->merge(['request_uuid' => count($keys) > 1 ? $keys : ($keys[0] ?? null)]);
    }

    public function rules(): array
    {
        return [
            ...Arr::only(CompanyFields::rules(true), ['name', 'website']),
            'owner_id' => $this->isMethod('post')
                ? Fields::id()->required()->rule(Rule::exists(User::class, 'id'))
                : FluentRule::field()->rule('missing'),
            'user_id' => FluentRule::field()->rule('missing'),
            'company_status' => FluentRule::field()->rule('missing'),
            'request_uuid' => FluentRule::uuid()->nullable(),
        ];
    }
}
