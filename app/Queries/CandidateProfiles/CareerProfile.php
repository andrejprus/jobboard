<?php

namespace App\Queries\CandidateProfiles;

use App\Models\CandidateProfiles\Profile;
use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\Resumes\Resume;
use App\Models\Settings\PlatformSetting;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Support\Arr;

final class CareerProfile
{
    public function describeForEdit(User $user): array
    {
        return [...$this->describe($user), ...PlatformSetting::candidateProfileConfiguration()];
    }

    public function describe(User $user, ?bool $hasResume = null): array
    {
        $record = Profile::query()->select(['id', 'data'])->where('user_id', $user->id)->withExists('coverImage')->first();
        $profile = $record->data ?? [];
        $skill = new Skill;
        $skills = $user->skills()->select($skill->qualifyColumns(['id', 'name']))
            ->withAggregate('referenceEntry as labels', 'labels')->orderBy($skill->qualifyColumn('name'))->get()
            ->map(fn (Skill $entry) => ['id' => $entry->id, 'name' => ReferenceCatalog::label($entry, app()->getLocale(), config('app.fallback_locale'))]);

        $entryTypes = ProfileEntry::query()->where('user_id', $user->id)->distinct()->pluck('type')->all();

        return [
            'user' => $user,
            'profile' => $profile,
            'has_cover' => isset($profile['cover_file']) || (bool) $record?->getAttribute('cover_image_exists'),
            'skills' => $skills,
            'completion' => self::completion(
                $profile,
                $skills->isNotEmpty(),
                $entryTypes,
                $hasResume ?? Resume::query()->where('user_id', $user->id)->whereHas('versions')->exists(),
            ),
        ];
    }

    public static function hasProfession(array $profile): bool
    {
        return filled($profile['profession_code'] ?? null)
            || filled($profile['subcategory_code'] ?? null)
            || filled($profile['profession'] ?? null);
    }

    public static function completion(array $profile, bool $hasSkills, array $entryTypes, bool $hasResume): array
    {
        $preferences = (array) ($profile['job_preferences'] ?? []);
        $items = [
            'headline' => filled($profile['headline'] ?? null),
            'summary' => filled($profile['about'] ?? null),
            'profession' => self::hasProfession($profile),
            'skills' => $hasSkills,
            'experience' => in_array('work', $entryTypes, true) || in_array('portfolio', $entryTypes, true),
            'education' => in_array('education', $entryTypes, true) || in_array('certificate', $entryTypes, true),
            'languages' => in_array('language', $entryTypes, true),
            'preferences' => filled(Arr::get($preferences, 'desired_job_title', $profile['preferences']['desired_positions'] ?? null))
                || filled(Arr::get($preferences, 'desired_categories', $profile['preferences']['category_ids'] ?? null))
                || filled($preferences['desired_subcategory_codes'] ?? null)
                || filled($preferences['desired_profession_codes'] ?? null),
            'resume' => $hasResume,
        ];

        return [
            'percent' => (int) round(count(array_filter($items)) / count($items) * 100),
            'missing' => array_keys(array_filter($items, fn (bool $present) => ! $present)),
        ];
    }
}
