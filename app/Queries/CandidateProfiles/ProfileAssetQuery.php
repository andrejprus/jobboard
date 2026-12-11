<?php

namespace App\Queries\CandidateProfiles;

use App\Models\CandidateProfiles\Profile;
use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\Companies\Company;
use App\Models\Users\User;
use App\Services\Settings\CandidateVisibility;

final class ProfileAssetQuery
{
    public function visibleUser(?Company $company, int $candidate, string $field, ?User $viewer = null): int
    {
        return CandidateVisibility::whereField(CandidateVisibility::forCandidate($company, $candidate, $viewer), $field, $company)
            ->firstOrFail()->id;
    }

    public function avatar(int $userId): array
    {
        $profile = Profile::query()->where('user_id', $userId)->value('data') ?? [];
        if (isset($profile['avatar_path'], $profile['avatar_mime'])) {
            return ['path' => $profile['avatar_path'], 'mime' => $profile['avatar_mime'], 'name' => 'avatar'];
        }

        $person = User::query()->where('is_demo', true)->with('avatarAsset')->findOrFail($userId);
        abort_unless($person->avatarAsset !== null, 404);

        return ['catalog' => $person->avatarAsset];
    }

    public function portfolio(int $userId, int $id, string $asset, array $visibility): array
    {
        $entry = ProfileEntry::query()->where('user_id', $userId)->where('type', 'portfolio')
            ->whereIn('data->visibility', $visibility)->findOrFail($id);
        $file = collect($entry->data['attachment_files'] ?? [])->firstWhere('id', $asset);
        abort_unless($file, 404);

        return $file;
    }

    public function certificate(ProfileEntry $entry): array
    {
        abort_unless($entry->type === 'certificate' && isset($entry->data['document_path']), 404);

        return [
            'path' => $entry->data['document_path'],
            'name' => $entry->data['document_name'],
        ];
    }
}
