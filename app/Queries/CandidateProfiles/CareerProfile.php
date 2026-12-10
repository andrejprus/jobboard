<?php

namespace App\Queries\CandidateProfiles;

use App\Models\CandidateProfiles\Profile;
use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\Resumes\Resume;
use App\Models\Users\User;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Database\Query\JoinClause;

final class CareerProfile
{
    public function describe(User $user, ?bool $hasResume = null): array
    {
        $profile = Profile::query()->where('user_id', $user->id)->value('data') ?? [];
        $skills = $user->skills()->leftJoin('reference_entries as registry', fn (JoinClause $join) => $join
            ->on('registry.native_id', '=', 'skills.id')->where('registry.kind', 'skills'))
            ->orderBy('skills.name')->get(['skills.id', 'skills.name', 'registry.labels'])
            ->map(fn ($skill) => ['id' => $skill->id, 'name' => ReferenceCatalog::label($skill, app()->getLocale(), config('app.fallback_locale'))]);

        $entryTypes = ProfileEntry::query()->where('user_id', $user->id)->distinct()->pluck('type')->all();

        return [
            'user' => $user,
            'profile' => $profile,
            'skills' => $skills,
            'completion' => self::completion(
                $profile,
                $skills->isNotEmpty(),
                $entryTypes,
                $hasResume ?? Resume::query()->where('user_id', $user->id)->whereHas('versions')->exists(),
            ),
        ];
    }

    public static function completion(array $profile, bool $hasSkills, array $entryTypes, bool $hasResume): array
    {
        $items = [
            'headline' => filled($profile['headline'] ?? null),
            'summary' => filled($profile['about'] ?? null),
            'profession' => filled($profile['profession_code'] ?? null) || filled($profile['profession'] ?? null),
            'skills' => $hasSkills,
            'experience' => in_array('work', $entryTypes, true) || in_array('portfolio', $entryTypes, true),
            'education' => in_array('education', $entryTypes, true) || in_array('certificate', $entryTypes, true),
            'languages' => in_array('language', $entryTypes, true),
            'preferences' => filled($profile['job_preferences']['desired_job_title'] ?? null)
                || filled($profile['job_preferences']['desired_categories'] ?? null)
                || filled($profile['preferences']['desired_positions'] ?? null),
            'resume' => $hasResume,
        ];

        return [
            'percent' => (int) round(count(array_filter($items)) / count($items) * 100),
            'missing' => array_keys(array_filter($items, fn (bool $present) => ! $present)),
        ];
    }
}
