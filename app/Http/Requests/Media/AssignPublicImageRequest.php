<?php

namespace App\Http\Requests\Media;

use App\Models\Geography\City;
use App\Models\JobCategories\Category;
use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class AssignPublicImageRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        $model = match ($this->input('kind')) {
            'city' => City::class,
            'job' => JobListing::class,
            default => Category::class,
        };

        return [
            'kind' => FluentRule::string()->required()->in(['category', 'city', 'job']),
            'target_id' => FluentRule::integer()->required()->min(1)->rule(Rule::exists($model, 'id')),
        ];
    }
}
