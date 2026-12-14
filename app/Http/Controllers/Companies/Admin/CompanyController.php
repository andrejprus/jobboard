<?php

namespace App\Http\Controllers\Companies\Admin;

use App\Actions\Companies\CreateAdminCompany;
use App\Actions\Companies\DeleteAdminCompany;
use App\Actions\Companies\ModerateCompany;
use App\Actions\Companies\ReplaceAdminCompany;
use App\Actions\Companies\SetCompanyStatus;
use App\Actions\Companies\VerifyCompany;
use App\Enums\Companies\CompanyReviewAction;
use App\Enums\Companies\CompanyStatus;
use App\Http\Requests\Companies\SaveAdminCompanyRequest;
use App\Http\Requests\Companies\SearchAdminCompaniesRequest;
use App\Http\Requests\Moderation\ModerateCompanyRequest;
use App\Http\Resources\Companies\Admin\CompanyAdminDetailResource;
use App\Http\Resources\Companies\Admin\CompanyAdminResource;
use App\Models\Companies\Company;
use App\Queries\Companies\AdminCompanyCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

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

    public function store(SaveAdminCompanyRequest $request, CreateAdminCompany $create, AdminCompanyCatalog $catalog): JsonResponse
    {
        $company = $create->handle($request->user(), $request->validated());

        return $this->show($company, $catalog)->response()->setStatusCode(201);
    }

    public function replace(SaveAdminCompanyRequest $request, Company $company, ReplaceAdminCompany $replace, AdminCompanyCatalog $catalog): CompanyAdminDetailResource
    {
        $replace->handle($request->user(), $company, $request->validated());

        return $this->show($company, $catalog);
    }

    public function destroy(Request $request, Company $company, DeleteAdminCompany $delete): Response
    {
        $delete->handle($request->user(), $company);

        return response()->noContent();
    }

    public function update(
        ModerateCompanyRequest $request,
        Company $company,
        ModerateCompany $moderate,
        VerifyCompany $verify,
        SetCompanyStatus $setStatus,
        AdminCompanyCatalog $catalog,
    ): CompanyAdminDetailResource {
        if ($request->validated('company_status') !== null) {
            $setStatus->handle($request->user(), $company, CompanyStatus::from($request->validated('company_status')), $request->validated('note'));

            return new CompanyAdminDetailResource($catalog->details($company));
        }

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
