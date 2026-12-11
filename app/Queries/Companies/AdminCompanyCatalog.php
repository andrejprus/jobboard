<?php

namespace App\Queries\Companies;

use App\Enums\Companies\CompanyCatalogSort;
use App\Enums\Companies\CompanyDocumentVisibility;
use App\Enums\Companies\CompanyStatus;
use App\Enums\Companies\CompanyVerificationStatus;
use App\Enums\System\SortDirection;
use App\Filters\BooleanSearch;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Users\User;
use App\Queries\Audit\AdminHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Schema;

final class AdminCompanyCatalog
{
    public function paginate(array $filters, int $pageSize): LengthAwarePaginator
    {
        $companies = $this->query();
        if ($search = $filters['search'] ?? null) {
            BooleanSearch::whereContains($companies, 'name', $search);
        }
        if (isset($filters['status'])) {
            $status = CompanyVerificationStatus::from($filters['status']);
            $companies->where(function (Builder $matches) use ($status): void {
                $matches->whereRelation('adminReview', 'status', $status);
                if ($status === CompanyVerificationStatus::Pending || $status === CompanyVerificationStatus::Verified) {
                    $matches->orWhere(fn (Builder $legacy) => $legacy->whereDoesntHave('adminReview')
                        ->when($status === CompanyVerificationStatus::Verified,
                            fn (Builder $verified) => $verified->whereNotNull('verified_at'),
                            fn (Builder $pending) => $pending->whereNull('verified_at')));
                }
            });
        }

        if (isset($filters['company_status'])) {
            $companies->where('company_status', CompanyStatus::from($filters['company_status']));
        }

        $sort = isset($filters['sort']) ? CompanyCatalogSort::from($filters['sort']) : CompanyCatalogSort::CreatedAt;
        $direction = isset($filters['direction']) ? SortDirection::from($filters['direction']) : SortDirection::Desc;

        return $companies->orderBy($sort->value, $direction->value)->latest('id')
            ->paginate($pageSize, page: (int) ($filters['page'] ?? 1));
    }

    public function details(Company $company): array
    {
        $company = $this->query()->whereKey($company->id)->firstOrFail();
        $member = new CompanyMember;
        $user = new User;
        $members = Schema::hasTable($member->getTable()) ? $company->members()->whereHas('user')
            ->with('user:id,name')->orderBy(User::query()->select('name')
            ->whereColumn($user->getQualifiedKeyName(), $member->qualifyColumn('user_id')))
            ->limit(100)->get() : [];

        return [
            'company' => $company,
            'team' => $members,
            'verification_documents' => $company->verificationDocuments()
                ->latest('id')->limit(50)->get(['id', 'name', 'mime_type', 'size_bytes', 'created_at']),
            'company_documents' => $company->documents()
                ->where('visibility', CompanyDocumentVisibility::Administrators)->latest('id')->limit(50)
                ->get(['id', 'type', 'title', 'filename', 'mime', 'size_bytes']),
            'history' => AdminHistory::for($company, ['company']),
        ];
    }

    /** @return Builder<Company> */
    private function query(): Builder
    {
        return Company::query()->with(['user:id,name', 'adminReview'])
            ->when(Schema::hasTable((new CompanyProfile)->getTable()), fn (Builder $companies) => $companies
                ->with('publicProfile:company_id,legal_name,registration_number,country,legal_address,industry,size'))
            ->withCount([
                'applications', 'applications as hires_count' => fn (Builder $applications) => $applications->hiredOrPreviouslyHired(),
                'reports', 'jobs as active_jobs_count' => fn (Builder $jobs) => $jobs->available(),
            ]);
    }
}
