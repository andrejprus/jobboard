<?php

namespace App\Http\Requests\Moderation;

use App\Enums\Moderation\ReportStatus;
use App\Http\Requests\Administration\AdminPageRequest;
use SanderMuller\FluentValidation\FluentRule;

final class SearchReportsRequest extends AdminPageRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'status' => FluentRule::field()->sometimes()->nullable()->enum(ReportStatus::class)];
    }
}
