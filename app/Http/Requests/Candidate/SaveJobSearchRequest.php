<?php

namespace App\Http\Requests\Candidate;

use SanderMuller\FluentValidation\FluentRule;

final class SaveJobSearchRequest extends JobDiscoveryRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'title' => FluentRule::string()->required()->max(100)];
    }
}
