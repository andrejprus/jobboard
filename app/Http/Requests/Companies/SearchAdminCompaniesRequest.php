<?php

namespace App\Http\Requests\Companies;

use App\Http\Requests\Administration\AdminPageRequest;
use App\Rules\Fields;

final class SearchAdminCompaniesRequest extends AdminPageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'search' => Fields::text(255)->nullable(),
            'status' => Fields::text(32)->nullable()->in(['pending', 'documents_requested', 'verified', 'rejected']),
            'sort' => Fields::text(32)->sometimes()->in(['id', 'name', 'created_at']),
            'direction' => Fields::text(4)->sometimes()->in(['asc', 'desc']),
        ];
    }
}
