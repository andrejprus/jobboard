<?php

namespace App\Queries\Identity;

use App\Enums\Identity\Cabinet;
use App\Enums\Identity\OnboardingStep;
use App\Enums\Identity\OnboardingStepState;
use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyInvitation;
use App\Models\Identity\OnboardingProgress;
use App\Models\Resumes\Resume;
use App\Models\Users\User;
use App\Queries\CandidateProfiles\CareerProfile;
use App\Queries\Verification\CompanyVerificationDocuments;
use App\Services\CandidateProfiles\WorkPreferences;
use App\Services\CompanyTeams\CompanyAccess;

final readonly class OnboardingStatus
{
    public function __construct(private CompanyVerificationDocuments $documents) {}

    /** @return array{company_id: ?int, version: int, current_step: ?OnboardingStep, finished_at: ?string, can_finish: bool, steps: list<array{step: OnboardingStep, state: OnboardingStepState}>} */
    public function read(User $user, Cabinet $cabinet, ?Company $company, ?OnboardingProgress $progress = null): array
    {
        if ($cabinet === Cabinet::Employer && $company === null) {
            return ['company_id' => null, 'version' => 0, 'current_step' => null, 'finished_at' => null, 'can_finish' => false, 'steps' => []];
        }

        $progress ??= OnboardingProgress::forWorkspace($user, $company)->first();
        $evidence = $company === null ? $this->candidateEvidence($user, $progress) : $this->companyEvidence($user, $company);
        $steps = [];
        $next = null;
        $first = null;
        $hasCurrent = false;
        foreach (OnboardingStep::forCabinet($cabinet) as $step) {
            $state = $evidence[$step->value];
            if ($state === OnboardingStepState::Pending && in_array($step->value, $progress->skipped_steps ?? [], true)) {
                $state = OnboardingStepState::Skipped;
            }
            $steps[] = ['step' => $step, 'state' => $state];
            if ($state !== OnboardingStepState::Unavailable) {
                $first ??= $step;
                $hasCurrent = $hasCurrent || $step === $progress?->current_step;
            }
            if (! $state->resolved()) {
                $next ??= $step;
            }
        }

        return [
            'company_id' => $company?->id,
            'version' => $progress->version ?? 0,
            'current_step' => $hasCurrent ? $progress?->current_step : ($next ?? $first),
            'finished_at' => $next === null ? $progress?->finished_at?->toISOString() : null,
            'can_finish' => $next === null,
            'steps' => $steps,
        ];
    }

    /** @return array<string, OnboardingStepState> */
    private function candidateEvidence(User $user, ?OnboardingProgress $progress): array
    {
        $profile = $user->careerProfile()->value('data') ?? [];
        $preferences = WorkPreferences::resolve($profile);
        $hasPreferences = array_any([
            $preferences['desired_job_title'], $preferences['desired_categories'],
            $preferences['desired_subcategory_codes'], $preferences['desired_profession_codes'],
            $preferences['preferred_industries'], $preferences['preferred_countries'],
            $preferences['preferred_employment_types'], $preferences['preferred_work_modes'],
            $preferences['preferred_contract_types'], $preferences['preferred_schedule'],
        ], filled(...));

        return array_map(self::basedOn(...), [
            OnboardingStep::Identity->value => filled($user->first_name) && filled($user->last_name),
            OnboardingStep::Profession->value => CareerProfile::hasProfession($profile),
            OnboardingStep::Skills->value => $user->skills()->exists(),
            OnboardingStep::Location->value => filled($profile['country_code'] ?? $user->country_code),
            OnboardingStep::Preferences->value => $hasPreferences,
            OnboardingStep::Salary->value => $preferences['expected_salary_min'] !== null || $preferences['expected_salary_max'] !== null,
            OnboardingStep::Resume->value => Resume::query()->where('user_id', $user->id)->whereHas('versions')->exists(),
            OnboardingStep::Privacy->value => $progress?->privacy_reviewed_at !== null,
        ]);
    }

    /** @return array<string, OnboardingStepState> */
    private function companyEvidence(User $user, Company $company): array
    {
        $profile = $company->publicProfile()->first();
        $canManageTeam = CompanyAccess::allows($user, $company, CompanyAccess::TEAM_MANAGE);
        $canCreateJob = CompanyAccess::allows($user, $company, CompanyAccess::JOBS_MANAGE);

        return [
            OnboardingStep::Company->value => self::basedOn(filled($company->name)),
            OnboardingStep::Legal->value => self::basedOn(filled($profile?->legal_name) || filled($profile?->registration_number)),
            OnboardingStep::Office->value => self::basedOn(filled($profile?->country_code)),
            OnboardingStep::Industry->value => self::basedOn($profile?->industry_id !== null || filled($profile?->industry)),
            OnboardingStep::Size->value => self::basedOn(filled($profile?->size) || $profile?->employee_count !== null),
            OnboardingStep::Logo->value => self::basedOn(filled($company->logo)),
            OnboardingStep::Description->value => self::basedOn(filled($company->description) || filled($profile?->short_description)),
            OnboardingStep::Team->value => $canManageTeam ? self::basedOn($this->hasTeam($company)) : OnboardingStepState::Unavailable,
            OnboardingStep::Verification->value => $company->verified_at !== null ? OnboardingStepState::Done
                : ($this->documents->hasSubmitted($company) ? OnboardingStepState::Submitted : OnboardingStepState::Pending),
            OnboardingStep::Vacancy->value => $canCreateJob
                ? self::basedOn($company->jobs()->whereNull('archived_at')->exists())
                : OnboardingStepState::Unavailable,
        ];
    }

    private function hasTeam(Company $company): bool
    {
        return $company->members()->where('active', true)->where('user_id', '<>', $company->user_id)->exists()
            || CompanyInvitation::query()->where('company_id', $company->id)->whereNull('accepted_at')
                ->whereNull('revoked_at')->where('expires_at', '>', now())->exists();
    }

    private static function basedOn(bool $done): OnboardingStepState
    {
        return $done ? OnboardingStepState::Done : OnboardingStepState::Pending;
    }
}
