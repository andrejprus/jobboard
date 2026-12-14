<?php

namespace App\Http\Requests\AtsPipeline;

use App\Enums\Applications\ApplicationStatus;
use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Rules\Fields;
use App\Rules\JobOffers\ValidApplicationStatusTransition;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\Rules\ArrayRule;

final class UpdatePipelineStagesRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::STAGES_MANAGE;

    public function after(): array
    {
        return [static function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $stages = array_values($validator->validated()['stages']);
            if (($stages[0]['public_status'] ?? null) !== ApplicationStatus::Pending->value) {
                $validator->errors()->add('stages', __('recruitment_validation.pipeline.first_stage'));
            }
        }];
    }

    public function rules(): array
    {
        return [
            'stages' => FluentRule::array()->required()->min(2),
            'stages.*' => self::stageDefinition(),
        ];
    }

    private static function stageDefinition(): ArrayRule
    {
        return FluentRule::array(['key', 'name', 'public_status'])->required()->children([
            'key' => Fields::text(40)->required()->distinct()->regex(ValidApplicationStatusTransition::STAGE_KEY),
            'name' => Fields::text(60)->required(),
            'public_status' => FluentRule::enum(
                ApplicationStatus::class,
                static fn (Enum $rule) => $rule->only(ApplicationStatus::PIPELINE),
            )->nullable(),
        ]);
    }

    /** @return list<array{key: string, name: string, public_status: ?ApplicationStatus}> */
    public function stages(): array
    {
        return array_map(static fn (array $stage) => [
            ...$stage,
            'public_status' => isset($stage['public_status']) ? ApplicationStatus::from($stage['public_status']) : null,
        ], array_values($this->validated('stages')));
    }
}
