<?php

namespace App\Http\Requests\Users;

use App\Enums\Identity\Cabinet;
use App\Enums\System\SortDirection;
use App\Enums\Users\AccountStatus;
use App\Enums\Users\UserCatalogSort;
use App\Http\Requests\Administration\AdminPageRequest;
use App\Rules\Fields;
use SanderMuller\FluentValidation\Rules\StringRule;

class AdminUserCatalogRequest extends AdminPageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'search' => Fields::text(255)->nullable(),
            'country' => Fields::text(100)->nullable(),
            'locale' => Fields::text(12)->nullable(),
            'role' => Fields::text(32)->nullable()->enum(Cabinet::class),
            'direction' => Fields::text(4)->sometimes()->enum(SortDirection::class),
            'sort' => Fields::text(32)->sometimes()->enum(UserCatalogSort::class),
            'status' => $this->statusRule(),
        ];
    }

    protected function statusRule(): StringRule
    {
        return Fields::text(32)->nullable()->enum(AccountStatus::class);
    }
}
