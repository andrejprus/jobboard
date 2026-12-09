<?php

namespace App\Http\Requests\Jobs;

use App\Enums\Jobs\JobFormIntent;
use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class PublishJobFormRequest extends CompanyFilterRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'revision' => Fields::id()->required(),
            'intent' => FluentRule::field()
                ->sometimes()
                ->required()
                ->in(array_column(JobFormIntent::cases(), 'value')),
        ];
    }

    public function intent(): JobFormIntent
    {
        return JobFormIntent::from($this->validated('intent', JobFormIntent::Publish->value));
    }
}
