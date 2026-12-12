<?php

namespace App\Services\CandidateProfiles;

use App\Models\CandidateProfiles\ProfileEntry;
use Illuminate\Support\Facades\Route;

final class ProfileAssets
{
    public static function coverUrl(int $userId, string $audience, ?int $companyId = null): string
    {
        if ($audience === 'candidate') {
            return route('audience.candidate.profile.cover.show', [], false);
        }

        return route("audience.{$audience}.candidate-cover", array_filter(['candidate' => $userId, 'company_id' => $companyId]), false);
    }

    public static function avatarUrl(array $profile, int $userId, string $audience, ?int $companyId = null, bool $hasCatalogAvatar = false): ?string
    {
        if (empty($profile['avatar_path']) && ! $hasCatalogAvatar) {
            return $profile['avatar'] ?? null;
        }

        if ($audience === 'candidate') {
            return route('audience.candidate.profile.avatar.show', [], false);
        }

        $name = "audience.{$audience}.candidate-avatar";

        return Route::has($name) ? route($name, array_filter(['candidate' => $userId, 'company_id' => $companyId]), false) : null;
    }

    public static function portfolioProjection(ProfileEntry $entry, string $audience, ?int $companyId = null): array
    {
        $assets = [];
        foreach ($entry->data['attachment_files'] ?? [] as $asset) {
            $name = $audience === 'candidate' ? 'audience.candidate.profile.entries.assets' : "audience.{$audience}.candidate-portfolio.asset";
            if (! Route::has($name)) {
                continue;
            }

            $parameters = ['id' => $entry->id, 'asset' => $asset['id']];
            if ($audience !== 'candidate') {
                $parameters += array_filter(['candidate' => $entry->user_id, 'company_id' => $companyId]);
            }

            $assets[] = [
                'id' => $asset['id'], 'name' => $asset['name'], 'kind' => $asset['kind'],
                'url' => route($name, $parameters, false),
            ];
        }

        return [
            'id' => $entry->id, 'type' => $entry->type,
            'details' => array_intersect_key($entry->data, array_flip([
                'title', 'description', 'description_document', 'project_url', 'repository_url', 'completed_at', 'visibility', 'skill_ids',
            ])),
            'assets' => $assets,
        ];
    }
}
