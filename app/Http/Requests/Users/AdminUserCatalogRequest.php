<?php

namespace App\Http\Requests\Users;

use App\Http\Requests\Administration\AdminPageRequest;
use App\Rules\Fields;

class AdminUserCatalogRequest extends AdminPageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'search' => Fields::text(255)->nullable(),
            'country' => Fields::text(100)->nullable(),
            'locale' => Fields::text(12)->nullable(),
            'role' => Fields::text(32)->nullable()->in(['candidate', 'employer', 'admin']),
            'direction' => Fields::text(4)->sometimes()->in(['asc', 'desc']),
            'sort' => Fields::text(32)->sometimes()->in(['id', 'name', 'email', 'created_at', 'status']),
            'status' => Fields::text(32)->nullable()->in($this->statuses()),
        ];
    }

    protected function statuses(): array
    {
        return ['active', 'blocked'];
    }
}
