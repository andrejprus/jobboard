<?php

namespace App\Http\Requests\Audit;

use App\Http\Requests\Administration\FiltersByReference;
use App\Http\Requests\Administration\AdminPageRequest;
use App\Rules\Fields;

final class SearchAuditLogRequest extends AdminPageRequest
{
    use FiltersByReference;

    public function rules(): array
    {
        return [...parent::rules(), ...$this->referenceFilter(), 'search' => Fields::text(255)->sometimes()->nullable()];
    }
}
