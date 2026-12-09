<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Requests\Admin\AdminFilters;
use App\Http\Resources\Admin\CompanyAdminResource;
use App\Models\Application;
use App\Models\Company;
use App\Models\Report;
use App\Support\Admin\AdminHistory;
use App\Support\Audit\AuditLogger;
use App\Support\BooleanSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class CompanyController
{
    public function index(AdminFilters $request): AnonymousResourceCollection
    {
        $companies = $this->query();
        if ($search = $request->validated('search')) {
            BooleanSearch::whereContains($companies, 'companies.name', $search);
        }
        if ($status = $request->validated('status')) {
            $companies->whereRaw("COALESCE(company_admin_reviews.status, CASE WHEN companies.verified_at IS NULL THEN 'pending' ELSE 'verified' END) = ?", [$status]);
        }

        $sort = match ($request->validated('sort')) {
            'name' => 'companies.name',
            'id' => 'companies.id',
            default => 'companies.created_at',
        };

        return CompanyAdminResource::collection($companies->orderBy($sort, $request->validated('direction', 'desc'))
            ->latest('companies.id')->paginate($request->pageSize())->withQueryString());
    }

    public function show(Request $request, Company $company): JsonResponse
    {
        $company = $this->query()->whereKey($company->id)->firstOrFail();
        $members = Schema::hasTable('company_members')
            ? DB::table('company_members')->join('users', 'users.id', '=', 'company_members.user_id')
                ->where('company_members.company_id', $company->id)->orderBy('users.name')->limit(100)
                ->get(['users.id', 'users.name', 'company_members.role', 'company_members.position', 'company_members.active'])
            : [];

        return response()->json(['data' => [
            ...(new CompanyAdminResource($company))->resolve($request),
            'team' => $members,
            'verification_documents' => DB::table('company_verification_documents')->where('company_id', $company->id)
                ->latest('id')->limit(50)->get(['id', 'name', 'mime_type', 'size_bytes', 'created_at']),
            'history' => AdminHistory::for($company, ['company']),
        ]]);
    }

    public function update(Request $request, Company $company, AuditLogger $audit): JsonResponse
    {
        $data = $request->validate([
            'action' => 'required|in:verify,reject,request_documents,restrict,restore',
            'note' => 'required_if:action,reject,request_documents,restrict|nullable|string|max:1000',
        ]);

        DB::transaction(function () use ($request, $company, $data, $audit) {
            $current = DB::table('company_admin_reviews')->where('company_id', $company->id)->first();
            $status = $current->status ?? ($company->verified_at ? 'verified' : 'pending');
            $action = $data['action'];

            $next = match ($action) {
                'verify' => 'verified',
                'reject' => 'rejected',
                'request_documents' => 'documents_requested',
                default => $status,
            };
            $restricted = match ($action) {
                'restrict' => true,
                'restore' => false,
                default => (bool) ($current->publishing_restricted ?? false),
            };

            DB::table('company_admin_reviews')->upsert([[
                'company_id' => $company->id, 'status' => $next, 'publishing_restricted' => $restricted,
                'note' => $data['note'] ?? null, 'updated_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
            ]], ['company_id'], ['status', 'publishing_restricted', 'note', 'updated_by', 'updated_at']);

            if (in_array($action, ['verify', 'reject', 'request_documents'], true)) {
                $company->forceFill([
                    'verified_at' => $next === 'verified' ? now() : null,
                    'verified_by' => $next === 'verified' ? $request->user()->id : null,
                ])->save();
            }

            $audit->record("company.{$action}", $company, [
                'before' => ['status' => $status, 'publishing_restricted' => (bool) ($current->publishing_restricted ?? false)],
                'after' => ['status' => $next, 'publishing_restricted' => $restricted],
                'reason' => $data['note'] ?? null,
            ]);
        }, 3);

        return $this->show($request, $company);
    }

    private function query(): Builder
    {
        $applications = Application::query()->join('job_listings', 'job_listings.id', '=', 'applications.job_id')
            ->whereColumn('job_listings.company_id', 'companies.id')->selectRaw('count(*)');
        $hires = (clone $applications)->where(fn (Builder $q) => $q
            ->where('applications.status', 'hired')
            ->when(Schema::hasTable('recruitment_stage_transitions'), fn (Builder $q) => $q->orWhereIn('applications.id',
                DB::table('recruitment_stage_transitions')->where('public_status', 'hired')->select('application_id'))));

        $companies = Company::query()->select('companies.*')->with('user:id,name')
            ->leftJoin('company_admin_reviews', 'company_admin_reviews.company_id', '=', 'companies.id')
            ->addSelect([
                'company_admin_reviews.status as verification_status', 'company_admin_reviews.note as verification_note',
                'company_admin_reviews.publishing_restricted',
            ])
            ->addSelect([
                'applications_count' => $applications,
                'hires_count' => $hires,
                'reports_count' => Report::query()->where('reportable_type', Company::class)->whereColumn('reportable_id', 'companies.id')->selectRaw('count(*)'),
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
