<?php

namespace App\Http\Requests\Seo;

use App\Rules\Fields;
use App\Services\Seo\Indexing\SearchConsoleProperty;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

final class SeoUrlInspectionRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(SearchConsoleProperty $property): array
    {
        return ['url' => Fields::text(2048)->bail()->required()->rule(
            static function (string $field, mixed $value, Closure $fail) use ($property): void {
                if (! is_string($value) || ! $property->permitsInspection($value, $property->configured())) {
                    $fail('seo_admin.search.invalid_url')->translate();
                }
            },
        )];
    }

    public function attributes(): array
    {
        return ['url' => __('seo_admin.search.inspect_url')];
    }
}
