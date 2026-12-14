<?php

namespace App\Http\Controllers\Companies\Admin;

use App\Actions\Companies\CreateAdminCompany;
use App\Actions\Companies\DeleteAdminCompany;
use App\Actions\Companies\DeleteCompanyReview;
use App\Actions\Companies\ModerateCompany;
use App\Actions\Companies\ReplaceAdminCompany;
use App\Actions\Companies\SetCompanyStatus;
use App\Actions\Companies\VerifyCompany;
use App\Data\Companies\CompanyReviewDetails;
use App\Enums\Companies\CompanyReviewAction;
use App\Enums\Companies\CompanyStatus;
use App\Enums\Companies\CompanyVerificationStatus;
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

        return CompanyAdminResource::collection($catalog->paginate($filters, $request->pageSize())->appends($filters))
            ->additional(['meta' => ['company_status_counts' => $catalog->statusCounts($filters)]]);
    }

    public function show(Request $request, Company $company, AdminCompanyCatalog $catalog): CompanyAdminDetailResource
    {
        return new CompanyAdminDetailResource($catalog->details($company, $request->user()->can('admin.users.roles')));
    }

    public function store(SaveAdminCompanyRequest $request, CreateAdminCompany $create, AdminCompanyCatalog $catalog): JsonResponse
    {
        $company = $create->handle($request->user(), $request->profileData());

        return $this->show($request, $company, $catalog)->response()->setStatusCode(201);
    }

    public function replace(SaveAdminCompanyRequest $request, Company $company, ReplaceAdminCompany $replace, AdminCompanyCatalog $catalog): CompanyAdminDetailResource
    {
        $replace->handle($request->user(), $company, $request->profileData());

        return $this->show($request, $company, $catalog);
    }

    public function destroyReview(Request $request, Company $company, DeleteCompanyReview $delete, AdminCompanyCatalog $catalog): CompanyAdminDetailResource
    {
        $delete->handle($request->user(), $company);

        return $this->show($request, $company, $catalog);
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

            return $this->show($request, $company, $catalog);
        }

        $decision = CompanyReviewAction::from($request->validated('action'));
        $note = $request->validated('note');
        if ($decision === CompanyReviewAction::Verify) {
            $verify->handle($request->user(), $company, $note);
        } else {
            $details = $decision === CompanyReviewAction::Review
                ? new CompanyReviewDetails(
                    CompanyVerificationStatus::from($request->validated('verification_status')),
                    (bool) $request->validated('publishing_restricted'),
                )
                : null;
            $moderate->handle($request->user(), $company, $decision, $note, $details);
        }

        return $this->show($request, $company, $catalog);
    }
}
