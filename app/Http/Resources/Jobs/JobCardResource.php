<?php

namespace App\Http\Resources\Jobs;

use App\Enums\Jobs\ApplicationMethod;
use App\Enums\Jobs\JobWorkMode;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use App\Services\JobCategories\ReferenceCatalog;
use App\Support\Jobs\ApplicationDeadline;
use App\Support\MinorUnits;
use App\Support\SalaryAmounts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin JobListing */
final class JobCardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $form = $this->relationLoaded('jobFormDetails') ? $this->jobFormDetails : null;
        $data = $form?->cardData() ?? [];
        $postedAt = $this->published_at ?? $this->created_at;
        $level = $data['career_level'] ?? null;
        $experience = $form?->relationLoaded('experienceLevel') ? $form->getRelation('experienceLevel') : null;
        $skills = $this->relationLoaded('skills') ? $this->skills : collect();
        $required = array_map('intval', $data['required_skill_ids'] ?? []);
        $priority = array_flip($required);
        $applicationUrl = $data['external_application_url'] ?? null;

        return [
            'work_format' => $data['work_format'] ?? null,
            'experience' => $level === null ? null : [
                'code' => $level,
                'label' => ReferenceCatalog::label((object) [
                    'name' => $experience?->name ?? $level, 'labels' => $experience?->labels,
                ], $request->attributes->get('api_locale') ?? app()->getLocale(), config('app.fallback_locale')),
            ],
            'salary' => self::salary($form),
            'salary_negotiable' => ! empty($data['salary']['visible']) && ! empty($data['salary']['negotiable']),
            'summary' => $data['summary'] ?? null,
            'is_new' => $postedAt !== null && $postedAt->betweenIncluded(now()->subDays(JobListing::NEW_DAYS), now()),
            'application_deadline_passed' => isset($data['application_deadline']) && ApplicationDeadline::hasPassed($data['application_deadline']),
            'external_application' => ($data['application_method'] ?? null) === ApplicationMethod::External->value
                && is_string($applicationUrl) && preg_match('~^https?://~i', $applicationUrl) === 1,
            'primary_skills' => $skills->sortBy(fn (Skill $skill) => $priority[$skill->id] ?? count($priority))
                ->take(5)->values()->map(fn (Skill $skill) => ['id' => $skill->id, 'name' => $skill->name])->all(),
        ];
    }

    public static function salaryText(JobListing $job): ?string
    {
        $salary = $job->relationLoaded('jobFormDetails') ? $job->jobFormDetails?->cardData()['salary'] ?? [] : [];

        return isset($salary['visible']) && ! $salary['visible'] ? null : (SalaryAmounts::jobLabel($salary) ?? $job->salary_range);
    }

    public static function locationText(JobListing $job): ?string
    {
        $format = $job->relationLoaded('jobFormDetails') ? $job->jobFormDetails?->cardData()['work_format'] ?? null : null;

        return $format === JobWorkMode::Remote->referenceCode() && $job->country === null && $job->city === null
            && $job->location === __('runtime.jobs.remote_location', locale: 'en')
            ? __('runtime.jobs.remote_location')
            : $job->location;
    }

    private static function salary(?JobFormDetails $form): ?array
    {
        $salary = $form?->cardData()['salary'] ?? [];
        $scale = MinorUnits::scale($salary['currency'] ?? null);
        if (empty($salary['visible']) || $scale === null || ($form->salary_min_minor === null && $form->salary_max_minor === null)) {
            return null;
        }

        return [
            'min' => $form->salary_min_minor === null ? null : MinorUnits::major($form->salary_min_minor, $scale),
            'max' => $form->salary_max_minor === null ? null : MinorUnits::major($form->salary_max_minor, $scale),
            'currency' => $salary['currency'],
            'period' => $salary['period'] ?? null,
            'basis' => $salary['basis'] ?? null,
        ];
    }
}
