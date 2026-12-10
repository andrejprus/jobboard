<?php

namespace App\Http\Controllers\Identity;

use App\Actions\Identity\SaveOnboardingProgress;
use App\Enums\Identity\Cabinet;
use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Http\Requests\Identity\UpdateOnboardingRequest;
use App\Http\Resources\Identity\OnboardingResource;
use App\Queries\Identity\OnboardingStatus;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\CompanyTeams\CompanyContext;
use Illuminate\Http\Request;

final readonly class OnboardingController
{
    public function __construct(private CompanyContext $companies, private OnboardingStatus $status) {}

    public function candidate(Request $request): OnboardingResource
    {
        return new OnboardingResource($this->status->read($request->user(), Cabinet::Candidate, null));
    }

    public function employer(CompanyFilterRequest $request): OnboardingResource
    {
        $user = $request->user();
        $company = $this->companies->selected($user, $request->companyId());
        abort_if($company !== null && ! CompanyAccess::allows($user, $company, CompanyAccess::COMPANY_MANAGE), 403);

        return new OnboardingResource($this->status->read($user, Cabinet::Employer, $company));
    }

    public function updateCandidate(UpdateOnboardingRequest $request, SaveOnboardingProgress $save): OnboardingResource
    {
        return new OnboardingResource($save->handle(
            $request->user(), Cabinet::Candidate, null, $request->operation(), $request->step(), $request->version(),
        ));
    }

    public function updateEmployer(UpdateOnboardingRequest $request, SaveOnboardingProgress $save): OnboardingResource
    {
        $user = $request->user();
        $company = $this->companies->require($user, $request->companyId(), CompanyAccess::COMPANY_MANAGE);

        return new OnboardingResource($save->handle(
            $user, Cabinet::Employer, $company, $request->operation(), $request->step(), $request->version(),
        ));
    }
}
