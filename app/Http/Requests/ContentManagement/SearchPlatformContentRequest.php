<?php

namespace App\Http\Requests\ContentManagement;

use App\Http\Requests\Support\PageRequest;
use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class SearchPlatformContentRequest extends PageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'id' => Fields::id()->nullable(),
            'q' => Fields::text(255)->nullable(),
            'slug' => Fields::text(80)->nullable(),
            'locale' => Fields::text(42)->nullable(),
            'title' => Fields::text(150)->nullable(),
            'body' => Fields::text(255)->nullable(),
            'status' => FluentRule::string()->nullable()->in(['draft', 'published']),
            'published_at' => FluentRule::date()->nullable()->format('Y-m-d'),
            'created_at' => FluentRule::date()->nullable()->format('Y-m-d'),
            'updated_at' => FluentRule::date()->nullable()->format('Y-m-d'),
        ];
    }
}
