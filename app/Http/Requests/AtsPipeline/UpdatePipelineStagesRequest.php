<?php

namespace App\Http\Requests\AtsPipeline;

use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Rules\JobOffers\ValidApplicationStatusTransition;
use App\Services\AtsPipeline\RecruitmentStage;
use App\Services\CompanyTeams\CompanyAccess;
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
            if (($stages[0]['public_status'] ?? null) !== 'pending') {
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
                    'public_status' => FluentRule::field()->nullable()->in(RecruitmentStage::PUBLIC_STATUSES),
                ])),
        ];
    }
}
