<?php

namespace App\Http\Controllers\CandidateProfiles\Candidate;

use App\Actions\CandidateProfiles\ManageProfileAvatar;
use App\Http\Requests\CandidateProfiles\StoreAvatarRequest;
use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Http\Resources\CandidateProfiles\Candidate\CandidatePrivateResource;
use App\Models\Companies\Company;
use App\Queries\CandidateProfiles\CareerProfile;
use App\Queries\CandidateProfiles\ProfileAssetQuery;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Integrations\CareerFileStorage;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfileAssetController
{
    public function __construct(private readonly CareerProfile $career) {}

    public function storeAvatar(StoreAvatarRequest $request, ManageProfileAvatar $avatar): CandidatePrivateResource
    {
        $user = $request->user();
        $avatar->store($user, $request->validated('avatar'));

        return new CandidatePrivateResource($this->career->describe($user));
    }

    public function removeAvatar(Request $request, ManageProfileAvatar $avatar): CandidatePrivateResource
    {
        $user = $request->user();
        $avatar->remove($user);

        return new CandidatePrivateResource($this->career->describe($user));
    }

    public function avatar(Request $request, ProfileAssetQuery $assets): StreamedResponse
    {
        return CareerFileStorage::read($assets->avatar($request->user()->id), inline: true);
    }

    public function publicAvatar(int $candidate, ProfileAssetQuery $assets): StreamedResponse
    {
        return CareerFileStorage::read($assets->avatar($assets->visibleUser(null, $candidate)), inline: true);
    }

    public function employerAvatar(CompanyFilterRequest $request, int $candidate, ProfileAssetQuery $assets): StreamedResponse
    {
        $candidateId = $assets->visibleUser($this->employerCompany($request), $candidate);

        return CareerFileStorage::read($assets->avatar($candidateId), inline: true);
    }

    public function portfolio(Request $request, int $id, string $asset, ProfileAssetQuery $assets): StreamedResponse
    {
        return $this->portfolioResponse($assets->portfolio($request->user()->id, $id, $asset, ['private', 'employers', 'public']));
    }

    public function publicPortfolio(int $candidate, int $id, string $asset, ProfileAssetQuery $assets): StreamedResponse
    {
        $candidateId = $assets->visibleUser(null, $candidate);

        return $this->portfolioResponse($assets->portfolio($candidateId, $id, $asset, ['public']));
    }

    public function employerPortfolio(CompanyFilterRequest $request, int $candidate, int $id, string $asset, ProfileAssetQuery $assets): StreamedResponse
    {
        $candidateId = $assets->visibleUser($this->employerCompany($request), $candidate);

        return $this->portfolioResponse($assets->portfolio($candidateId, $id, $asset, ['employers', 'public']));
    }

    private function employerCompany(CompanyFilterRequest $request): Company
    {
        $user = $request->user();
        $company = CompanyAccess::resolve($user, $request->companyId());
        abort_unless($company && CompanyAccess::allows($user, $company, CompanyAccess::CANDIDATES_SEARCH), 403);

        return $company;
    }

    private function portfolioResponse(array $file): StreamedResponse
    {
        return CareerFileStorage::read($file, inline: $file['kind'] === 'image');
    }
}
