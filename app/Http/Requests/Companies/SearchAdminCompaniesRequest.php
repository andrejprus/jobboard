<?php

namespace App\Http\Requests\Companies;

use App\Enums\Companies\CompanyCatalogSort;
use App\Enums\Companies\CompanyStatus;
use App\Enums\Companies\CompanyVerificationStatus;
use App\Enums\System\SortDirection;
use App\Http\Requests\Administration\AdminPageRequest;
use App\Rules\Fields;

final class SearchAdminCompaniesRequest extends AdminPageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'search' => Fields::text(255)->nullable(),
            'company_status' => Fields::text(32)->nullable()->enum(CompanyStatus::class),
            'status' => Fields::text(32)->nullable()->enum(CompanyVerificationStatus::class),
            'sort' => Fields::text(32)->sometimes()->enum(CompanyCatalogSort::class),
            'direction' => Fields::text(4)->sometimes()->enum(SortDirection::class),
        ];
    }
}
