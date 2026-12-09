<?php

namespace App\Http\Controllers\Api\V1\Employer;

use App\Http\Requests\Employer\CompanyProfileRequest;
use App\Http\Resources\Employer\ApplicationEmployerResource;
use App\Http\Resources\Employer\CompanyWorkspaceResource;
use App\Models\Company;
use App\Models\Recruitment\CompanyProfile;
use App\Support\Geography\CompanyLocation;
use App\Models\UserSetting;
use App\Support\Companies\CompanyAccess;
use App\Support\Companies\CompanyContext;
use App\Support\Recruitment\ApplicationQuery;
use App\Support\Recruitment\RecruitmentActivity;
use App\Support\Recruitment\RecruitmentMetrics;
use App\Support\Recruitment\RecruitmentScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class WorkspaceController
{
    public function companies(Request $request): JsonResponse
    {
        $user = $request->user();
        $companies = CompanyAccess::companies($user)->orderBy('name')->orderBy('id')->get()->map(fn (Company $company) => [
            ...$company->only(['id', 'name']),
            'role' => CompanyAccess::role($user, $company),
            'abilities' => array_values(array_filter(CompanyAccess::ABILITIES, fn (string $ability) => CompanyAccess::hasAbility($user, $company, $ability))),
            'can_create_jobs' => CompanyAccess::allows($user, $company, CompanyAccess::JOBS_MANAGE),
        ]);

        return response()->json(['data' => $companies, 'default_company_id' => CompanyAccess::resolve($user)?->id]);
    }

    public function dashboard(Request $request, CompanyContext $context): JsonResponse
    {
        $company = $context->selected();
        if (! $company) {
            return response()->json(['data' => ['company' => null]]);
        }
        $scope = new RecruitmentScope($company, $request->user());

        $metrics = $scope->can(CompanyAccess::APPLICATIONS_VIEW)
            ? (new RecruitmentMetrics($scope, []))->summary(CompanyAccess::APPLICATIONS_VIEW)
            : null;
        $latest = $scope->can(CompanyAccess::APPLICATIONS_VIEW)
            ? ApplicationEmployerResource::collection(
                ApplicationQuery::cards($scope)->latest('applications.created_at')->orderByDesc('applications.id')->limit(5)->get(),
            )->resolve($request)
            : [];
        $profile = (new CompanyWorkspaceResource($company, CompanyProfile::find($company->id)))->resolve($request);

        return response()->json(['data' => [
            'company' => Arr::only($profile, ['id', 'name', 'verified']),
            'role' => CompanyAccess::role($request->user(), $company),
            'metrics' => $metrics,
            'latest_applications' => $latest,
            'can_manage_jobs' => CompanyAccess::allows($request->user(), $company, CompanyAccess::JOBS_MANAGE),
        ]]);
    }

    public function company(Request $request, CompanyContext $context): JsonResponse
    {
        $company = $context->selected();
        if (! $company) {
            return response()->json(['data' => null]);
        }

        return $this->companyResponse($request, $company);
    }

    public function updateCompany(CompanyProfileRequest $request, CompanyContext $context): JsonResponse
    {
        $company = $context->require(CompanyAccess::COMPANY_MANAGE);
        $data = $request->validated();
        DB::transaction(function () use ($company, $request, $data) {
            $company->fill(Arr::only($data, ['name', 'website', 'description', 'logo']))->save();
            $fields = Arr::only($data, CompanyProfile::FIELDS);
            if ($fields !== []) {
                $profile = CompanyProfile::query()->firstOrNew(['company_id' => $company->id]);
                $profile->fill(CompanyLocation::merge($profile, $fields))->save();
            }
            RecruitmentActivity::record($company->id, $request->user()->id, 'company.updated', 'company', $company->id, ['fields' => array_keys($data)]);
        });

        return $this->companyResponse($request, $company);
    }

    public function settings(Request $request): JsonResponse
    {
        return response()->json(['data' => UserSetting::resolve($request->user())]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        return response()->json(['data' => UserSetting::store($request->user(), $request->all())]);
    }

    public function jobDetails(Request $request, CompanyContext $context, int $job): JsonResponse
    {
        $scope = new RecruitmentScope($context->require(), $request->user());
        $jobRecord = $scope->jobs()->findOrFail($job);
        $details = DB::table('recruitment_job_details')->where('company_id', $scope->company->id)->where('job_id', $job)->first();
        $hires = $scope->can(CompanyAccess::APPLICATIONS_VIEW)
            ? ApplicationQuery::withCases($scope)->where('applications.job_id', $job)->whereNull('applications.withdrawn_at')
                ->whereRaw("COALESCE(cases.public_status, applications.status) = 'hired'")->count()
            : null;
        $applications = $scope->can(CompanyAccess::APPLICATIONS_VIEW)
            ? $scope->applications()->where('job_id', $job)->select('id')
            : null;

        return response()->json(['data' => [
            'assigned_to' => $details->assigned_to ?? null,
            'priority' => $details->priority ?? 'normal',
            'openings' => $details->openings ?? 1,
            'hired' => $hires,
            'remaining' => $hires === null ? null : max(($details->openings ?? 1) - $hires, 0),
            'saves' => DB::table('candidate_favorites')->where('job_id', $job)->count(),
            'interviews' => $applications === null ? null : DB::table('recruitment_interviews')->whereIn('application_id', $applications)->whereNotIn('status', ['cancelled', 'declined'])->count(),
            'offers' => $applications === null ? null : DB::table('recruitment_stage_transitions')->whereIn('application_id', $applications)->where('public_status', 'offer')->distinct()->count('application_id'),
            'can_manage' => CompanyAccess::allows($scope->actor, $scope->company, CompanyAccess::JOBS_MANAGE, $jobRecord->id),
        ]]);
    }

    public function updateJobDetails(Request $request, CompanyContext $context, int $job): JsonResponse
    {
        $scope = new RecruitmentScope($context->require(), $request->user());
        $scope->jobs(CompanyAccess::JOBS_MANAGE)->findOrFail($job);
        $data = $request->validate([
            'assigned_to' => ['present', 'nullable', 'integer', 'min:1'],
            'priority' => ['required', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'openings' => ['required', 'integer', 'between:1,10000'],
        ]);
        $scope->assertAssignable(isset($data['assigned_to']) ? (int) $data['assigned_to'] : null, $job);
        DB::transaction(function () use ($scope, $job, $data) {
            DB::table('recruitment_job_details')->upsert([[
                ...$data, 'job_id' => $job, 'company_id' => $scope->company->id, 'created_at' => now(), 'updated_at' => now(),
            ]], ['job_id'], ['assigned_to', 'priority', 'openings', 'updated_at']);
            RecruitmentActivity::record($scope->company->id, $scope->actor->id, 'job.recruitment_updated', 'job', $job, $data);
        });

        return $this->jobDetails($request, $context, $job);
    }

    private function companyResponse(Request $request, Company $company): JsonResponse
    {
        $editable = CompanyAccess::hasAbility($request->user(), $company, CompanyAccess::COMPANY_MANAGE);
        $profile = (new CompanyWorkspaceResource($company, CompanyProfile::find($company->id)))->resolve($request);
        if (! $editable) {
            $profile['profile'] = Arr::except($profile['profile'], ['legal_address', 'legal_name', 'registration_number', 'vat_number', 'email', 'phone']);
        }
        $review = DB::table('company_admin_reviews')->where('company_id', $company->id)->first(['status', 'publishing_restricted', 'note']);

        return response()->json(['data' => [
            ...$profile,
            'verification' => [
                'status' => $review->status ?? ($company->verified_at === null ? 'unverified' : 'verified'),
                'publishing_restricted' => (bool) ($review->publishing_restricted ?? false),
                'note' => $editable ? ($review->note ?? null) : null,
            ],
            'can_manage' => $editable,
        ]]);
    }
}
