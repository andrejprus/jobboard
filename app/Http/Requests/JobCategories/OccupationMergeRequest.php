<?php

namespace App\Http\Requests\JobCategories;

use App\Http\Requests\Administration\AdminPageRequest;
use App\Models\JobCategories\ReferenceEntry;
use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class OccupationMergeRequest extends AdminPageRequest
{
    public function rules(): array
    {
        return [
            'target_id' => Fields::id()->required()->exists(ReferenceEntry::class, 'id'),
            'revision' => FluentRule::string()->required()->regex('/^[0-9a-f]{64}$/D'),
            'confirmed' => FluentRule::accepted()->required(),
        ];
    }
}
