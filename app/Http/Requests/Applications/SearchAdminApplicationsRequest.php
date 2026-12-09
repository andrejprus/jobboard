<?php

namespace App\Http\Requests\Applications;

use App\Http\Requests\Administration\AdminPageRequest;
use App\Rules\Fields;
use App\Services\AtsPipeline\RecruitmentStage;

final class SearchAdminApplicationsRequest extends AdminPageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'company' => Fields::id()->nullable(),
            'status' => Fields::text(32)->nullable()->in(RecruitmentStage::PUBLIC_STATUSES),
        ];
    }
}
