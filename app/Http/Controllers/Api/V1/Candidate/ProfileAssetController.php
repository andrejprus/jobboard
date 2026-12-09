<?php

namespace App\Http\Controllers\Api\V1\Candidate;

use App\Http\Requests\Candidate\CandidateCompanyContextRequest;
use App\Http\Requests\Candidate\StoreAvatarRequest;
use App\Http\Resources\Candidate\CandidatePrivateResource;
use App\Models\Candidate\Profile;
use App\Models\Candidate\ProfileEntry;
use App\Models\User;
use App\Support\Cabinets\CandidateVisibility;
use App\Support\Candidates\CareerProfile;
use App\Support\Candidates\ProfileAssets;
use App\Support\Companies\CompanyAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ProfileAssetController
{
    public function storeAvatar(StoreAvatarRequest $request): CandidatePrivateResource
    {
        $file = $request->validated('avatar');
        $asset = ProfileAssets::store($file, 'career-avatars', 'image');
        $user = $request->user();

        try {
            $oldPath = DB::transaction(function () use ($user, $asset) {
                $profile = Profile::query()->firstOrNew(['user_id' => $user->id]);
                $data = $profile->data ?? [];
                $oldPath = $data['avatar_path'] ?? null;
                unset($data['avatar']);
                $profile->data = [...$data, 'avatar_path' => $asset['path'], 'avatar_mime' => $asset['mime']];
                $profile->save();

                return $oldPath;
            }, attempts: 3);
        } catch (Throwable $exception) {
            ProfileAssets::remove($asset['path']);
            throw $exception;
        }

        ProfileAssets::remove($oldPath);

        return new CandidatePrivateResource(CareerProfile::describe($user));
    }

    public function removeAvatar(Request $request): CandidatePrivateResource
    {
        $user = $request->user();
        $oldPath = DB::transaction(function () use ($user) {
            $profile = Profile::query()->where('user_id', $user->id)->first();
            if (! $profile) {
                return null;
            }

            $data = $profile->data;
            $oldPath = $data['avatar_path'] ?? null;
            unset($data['avatar_path'], $data['avatar_mime'], $data['avatar']);
            $profile->data = $data;
            $profile->save();

            return $oldPath;
        }, attempts: 3);
        ProfileAssets::remove($oldPath);

        return new CandidatePrivateResource(CareerProfile::describe($user));
    }

    public function avatar(Request $request): StreamedResponse
    {
        return $this->avatarFor($request->user());
    }

    public function publicAvatar(int $candidate): StreamedResponse
    {
        return $this->avatarFor(CandidateVisibility::query(null)->findOrFail($candidate));
    }

    public function employerAvatar(CandidateCompanyContextRequest $request, int $candidate): StreamedResponse
    {
        return $this->avatarFor($this->employerCandidate($request, $candidate));
    }

    public function portfolio(Request $request, int $id, string $asset): StreamedResponse
    {
        return $this->portfolioFor($request->user()->id, $id, $asset, ['private', 'employers', 'public']);
    }

    public function publicPortfolio(int $candidate, int $id, string $asset): StreamedResponse
    {
        CandidateVisibility::query(null)->findOrFail($candidate);

        return $this->portfolioFor($candidate, $id, $asset, ['public']);
    }

    public function employerPortfolio(CandidateCompanyContextRequest $request, int $candidate, int $id, string $asset): StreamedResponse
    {
        $this->employerCandidate($request, $candidate);

        return $this->portfolioFor($candidate, $id, $asset, ['employers', 'public']);
    }

    private function employerCandidate(CandidateCompanyContextRequest $request, int $candidate): User
    {
        $data = $request->validated();
        $user = $request->user();
        $company = CompanyAccess::resolve($user, $data['company_id'] ?? null);
        abort_unless($company && CompanyAccess::allows($user, $company, CompanyAccess::CANDIDATES_SEARCH), 403);

        return CandidateVisibility::query($company)->findOrFail($candidate);
    }

    private function avatarFor(User $user): StreamedResponse
    {
        $profile = Profile::query()->where('user_id', $user->id)->value('data') ?? [];
        abort_unless(isset($profile['avatar_path'], $profile['avatar_mime']), 404);

        return ProfileAssets::read([
            'path' => $profile['avatar_path'], 'mime' => $profile['avatar_mime'], 'name' => 'avatar',
        ], inline: true);
    }

    private function portfolioFor(int $userId, int $id, string $asset, array $visibility): StreamedResponse
    {
        $entry = ProfileEntry::query()->where('user_id', $userId)->where('type', 'portfolio')
            ->whereIn('data->visibility', $visibility)->findOrFail($id);
        $file = collect($entry->data['attachment_files'] ?? [])->firstWhere('id', $asset);
        abort_unless($file, 404);

        return ProfileAssets::read($file, inline: $file['kind'] === 'image');
    }
}
