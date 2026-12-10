<?php

namespace App\Queries\Companies;

use App\Enums\Companies\CompanyCatalogSort;
use App\Enums\Companies\CompanyVerificationStatus;
use App\Enums\System\SortDirection;
use App\Filters\BooleanSearch;
use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\Moderation\Report;
use App\Queries\Audit\AdminHistory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class AdminCompanyCatalog
{
    public function paginate(array $filters, int $pageSize): LengthAwarePaginator
    {
        $companies = $this->query();
        if ($search = $filters['search'] ?? null) {
            BooleanSearch::whereContains($companies, 'companies.name', $search);
        }
        if (isset($filters['status'])) {
            $companies->whereRaw('COALESCE(company_admin_reviews.status, CASE WHEN companies.verified_at IS NULL THEN ? ELSE ? END) = ?', [
                CompanyVerificationStatus::Pending->value,
                CompanyVerificationStatus::Verified->value,
                CompanyVerificationStatus::from($filters['status'])->value,
            ]);
        }

        $sort = isset($filters['sort']) ? CompanyCatalogSort::from($filters['sort']) : CompanyCatalogSort::CreatedAt;
        $direction = isset($filters['direction']) ? SortDirection::from($filters['direction']) : SortDirection::Desc;

        return $companies->orderBy($sort->column(), $direction->value)->latest('companies.id')
            ->paginate($pageSize, page: (int) ($filters['page'] ?? 1));
    }

    public function details(Company $company): array
    {
        $company = $this->query()->whereKey($company->id)->firstOrFail();
        $members = Schema::hasTable('company_members')
            ? DB::table('company_members')->join('users', 'users.id', '=', 'company_members.user_id')
                ->where('company_members.company_id', $company->id)->orderBy('users.name')->limit(100)
                ->get(['users.id', 'users.name', 'company_members.role', 'company_members.position', 'company_members.active'])
            : [];

        return [
            'company' => $company,
            'team' => $members,
            'verification_documents' => DB::table('company_verification_documents')->where('company_id', $company->id)
                ->latest('id')->limit(50)->get(['id', 'name', 'mime_type', 'size_bytes', 'created_at']),
            'history' => AdminHistory::for($company, ['company']),
        ];
    }

    private function query(): Builder
    {
        $applications = Application::query()->join('job_listings', 'job_listings.id', '=', 'applications.job_id')
            ->whereColumn('job_listings.company_id', 'companies.id')->selectRaw('count(*)');
        $hires = (clone $applications)->hiredOrPreviouslyHired();

        $companies = Company::query()->select('companies.*')->with('user:id,name')
            ->leftJoin('company_admin_reviews', 'company_admin_reviews.company_id', '=', 'companies.id')
            ->withCasts(['verification_status' => CompanyVerificationStatus::class])
            ->addSelect([
                'company_admin_reviews.status as verification_status', 'company_admin_reviews.note as verification_note',
                'company_admin_reviews.publishing_restricted',
            ])
            ->addSelect([
                'applications_count' => $applications,
                'hires_count' => $hires,
                'reports_count' => Report::query()->where('reportable_type', (new Company)->getMorphClass())->whereColumn('reportable_id', 'companies.id')->selectRaw('count(*)'),
            ])
            ->withCount(['jobs as active_jobs_count' => fn (Builder $q) => $q->available()]);

        if (Schema::hasTable('company_profiles')) {
            $companies->leftJoin('company_profiles', 'company_profiles.company_id', '=', 'companies.id')
                ->addSelect(['company_profiles.legal_name', 'company_profiles.registration_number', 'company_profiles.country',
                    'company_profiles.legal_address', 'company_profiles.industry', 'company_profiles.size']);
        }

        return $companies;
    }
}
