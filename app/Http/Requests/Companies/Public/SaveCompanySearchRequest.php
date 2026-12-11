<?php

namespace App\Http\Requests\Companies\Public;

use App\Http\Requests\Companies\PublicCompanyPageRequest;
use SanderMuller\FluentValidation\FluentRule;

final class SaveCompanySearchRequest extends PublicCompanyPageRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'title' => FluentRule::string()->required()->max(100)];
    }

    public function selection(): array
    {
        return $this->safe()->except(['id', 'page', 'include']);
    }
}
