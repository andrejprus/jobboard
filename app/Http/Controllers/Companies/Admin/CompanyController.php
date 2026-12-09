<?php

namespace App\Http\Controllers\Companies\Admin;

use App\Actions\Companies\ModerateCompany;
use App\Actions\Companies\VerifyCompany;
use App\Enums\Companies\CompanyReviewAction;
use App\Http\Requests\Companies\SearchAdminCompaniesRequest;
use App\Http\Requests\Moderation\ModerateCompanyRequest;
use App\Http\Resources\Companies\Admin\CompanyAdminDetailResource;
use App\Http\Resources\Companies\Admin\CompanyAdminResource;
use App\Models\Companies\Company;
use App\Queries\Companies\AdminCompanyCatalog;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class CompanyController
{
    public function index(SearchAdminCompaniesRequest $request, AdminCompanyCatalog $catalog): AnonymousResourceCollection
    {
        $filters = $request->validated();

        return CompanyAdminResource::collection($catalog->paginate($filters, $request->pageSize())->appends($filters));
    }

    public function show(Company $company, AdminCompanyCatalog $catalog): CompanyAdminDetailResource
    {
        return new CompanyAdminDetailResource($catalog->details($company));
    }

    public function update(
        ModerateCompanyRequest $request,
        Company $company,
        ModerateCompany $moderate,
        VerifyCompany $verify,
        AdminCompanyCatalog $catalog,
    ): CompanyAdminDetailResource {
        $decision = CompanyReviewAction::from($request->validated('action'));
        $note = $request->validated('note');
        if ($decision === CompanyReviewAction::Verify) {
            $verify->handle($request->user(), $company, $note);
        } else {
            $moderate->handle($request->user(), $company, $decision, $note);
        }

        return new CompanyAdminDetailResource($catalog->details($company));
    }
}
