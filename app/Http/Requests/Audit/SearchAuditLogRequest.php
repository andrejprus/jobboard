<?php

namespace App\Http\Requests\Audit;

use App\Http\Requests\Administration\AdminPageRequest;
use App\Rules\Fields;

final class SearchAuditLogRequest extends AdminPageRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'search' => Fields::text(255)->sometimes()->nullable()];
    }
}
