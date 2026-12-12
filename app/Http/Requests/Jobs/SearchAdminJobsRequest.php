<?php

namespace App\Http\Requests\Jobs;

use App\Http\Requests\Administration\FiltersByReference;
use App\Enums\Jobs\JobAdminSort;
use App\Enums\Jobs\JobLifecycle;
use App\Enums\Moderation\ModerationStatus;
use App\Enums\System\SortDirection;
use App\Http\Requests\Administration\AdminPageRequest;
use App\Rules\Fields;

final class SearchAdminJobsRequest extends AdminPageRequest
{
    use FiltersByReference;

    public function rules(): array
    {
        return [
            ...parent::rules(), ...$this->referenceFilter(),
            'search' => Fields::text(255)->nullable(),
            'company' => Fields::id()->nullable(),
            'category' => Fields::id()->nullable(),
            'country' => Fields::text(100)->nullable(),
            'city' => Fields::text(100)->nullable(),
            'status' => Fields::text(32)->nullable()->enum(JobLifecycle::class),
            'moderation_status' => Fields::text(32)->nullable()->enum(ModerationStatus::class),
            'sort' => Fields::text(32)->sometimes()->enum(JobAdminSort::class),
            'direction' => Fields::text(4)->sometimes()->enum(SortDirection::class),
        ];
    }
}
