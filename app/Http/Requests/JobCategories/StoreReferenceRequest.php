<?php

namespace App\Http\Requests\JobCategories;

use App\Rules\Fields;
use App\Support\MinorUnits;
use Closure;

final class StoreReferenceRequest extends SaveReferenceRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'name' => Fields::text(150)->required(),
            'code' => $this->route('kind') === 'currencies'
                ? Fields::text(3)->required()->regex('/^[a-z]{3}$/D')->rule(static function (string $attribute, mixed $value, Closure $fail): void {
                    if (MinorUnits::scale($value) === null) {
                        $fail('validation.in')->translate();
                    }
                })
                : Fields::text(80)->sometimes()->regex('/^[a-z0-9][a-z0-9_-]*$/D'),
        ];
    }
}
