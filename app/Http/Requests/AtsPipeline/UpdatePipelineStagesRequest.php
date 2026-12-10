<?php

namespace App\Http\Requests\AtsPipeline;

use App\Enums\Applications\ApplicationStatus;
use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Rules\JobOffers\ValidApplicationStatusTransition;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\FluentRule;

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
            'stages' => FluentRule::array()->required()->between(2, 20)
                ->each(FluentRule::array(['key', 'name', 'public_status'])->required()->children([
                    'key' => FluentRule::string()->required()->distinct()->max(40)->regex(ValidApplicationStatusTransition::STAGE_KEY),
                    'name' => FluentRule::string()->required()->max(60),
                    'public_status' => FluentRule::enum(
                        ApplicationStatus::class,
                        static fn (Enum $rule) => $rule->only(ApplicationStatus::PIPELINE),
                    )->nullable(),
                ])),
        ];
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
