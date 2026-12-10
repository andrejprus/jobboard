<?php

namespace App\Actions\Identity;

use App\Enums\Identity\Cabinet;
use App\Enums\Identity\OnboardingOperation;
use App\Enums\Identity\OnboardingStep;
use App\Enums\Identity\OnboardingStepState;
use App\Exceptions\ApiProblem;
use App\Models\Companies\Company;
use App\Models\Identity\OnboardingProgress;
use App\Models\Users\User;
use App\Queries\Identity\OnboardingStatus;
use Illuminate\Support\Facades\DB;

final readonly class SaveOnboardingProgress
{
    public function __construct(private OnboardingStatus $status) {}

    public function handle(
        User $user,
        Cabinet $cabinet,
        ?Company $company,
        OnboardingOperation $operation,
        ?OnboardingStep $step,
        int $version,
    ): array {
        return DB::transaction(function () use ($user, $cabinet, $company, $operation, $step, $version): array {
            OnboardingProgress::query()->insertOrIgnore([
                'user_id' => $user->id,
                'company_id' => $company?->id,
                'workspace' => OnboardingProgress::workspace($company),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $progress = OnboardingProgress::forWorkspace($user, $company)->firstOrFail();
            ApiProblem::when($progress->version !== $version, 409, 'onboarding.stale');

            $state = $this->status->read($user, $cabinet, $company, $progress);
            if ($operation === OnboardingOperation::Finish) {
                ApiProblem::unless($state['can_finish'], 422, 'onboarding.steps_pending');
                $progress->finished_at ??= now();
            } else {
                $available = array_find($state['steps'], static fn (array $candidate): bool => $candidate['step'] === $step);
                if ($step === null || $available === null || $available['state'] === OnboardingStepState::Unavailable) {
                    throw ApiProblem::translated(422, 'onboarding.step_unavailable');
                }

                $this->applyStep($progress, $operation, $step, $available['state']);
            }

            $progress->version++;
            $progress->save();

            return $this->status->read($user, $cabinet, $company, $progress);
        }, attempts: 3);
    }

    private function applyStep(OnboardingProgress $progress, OnboardingOperation $operation, OnboardingStep $step, OnboardingStepState $state): void
    {
        if ($operation === OnboardingOperation::Skip) {
            ApiProblem::when($step->required() || $state !== OnboardingStepState::Pending, 422, 'onboarding.step_unavailable');
            $progress->skipped_steps = [...$progress->skipped_steps, $step->value];
            $progress->current_step = null;

            return;
        }

        if ($operation === OnboardingOperation::Review) {
            ApiProblem::unless($step === OnboardingStep::Privacy, 422, 'onboarding.step_unavailable');
            $progress->privacy_reviewed_at ??= now();
        }

        $progress->current_step = $step;
    }
}
