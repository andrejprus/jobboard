<?php

namespace App\Http\Requests\Applications;

use App\Enums\Applications\ApplicationStatus;
use App\Http\Requests\Administration\AdminPageRequest;
use App\Rules\Fields;
use Illuminate\Validation\Rules\Enum;

final class SearchAdminApplicationsRequest extends AdminPageRequest
{
    public const array STATUSES = [...ApplicationStatus::PIPELINE, ApplicationStatus::Withdrawn];

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'company' => Fields::id()->nullable(),
            'status' => Fields::text(32)->nullable()->enum(
                ApplicationStatus::class,
                static fn (Enum $rule) => $rule->only(self::STATUSES),
            ),
        ];
    }
}
