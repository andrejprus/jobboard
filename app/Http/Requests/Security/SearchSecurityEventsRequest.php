<?php

namespace App\Http\Requests\Security;

use App\Enums\Security\SecurityEventType;
use App\Http\Requests\Administration\AdminPageRequest;
use SanderMuller\FluentValidation\FluentRule;

final class SearchSecurityEventsRequest extends AdminPageRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'status' => FluentRule::field()->sometimes()->nullable()->enum(SecurityEventType::class)];
    }
}
