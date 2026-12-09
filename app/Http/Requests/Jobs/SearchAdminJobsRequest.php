<?php

namespace App\Http\Requests\Jobs;

use App\Http\Requests\Administration\AdminPageRequest;
use App\Rules\Fields;

final class SearchAdminJobsRequest extends AdminPageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'search' => Fields::text(255)->nullable(),
            'company' => Fields::id()->nullable(),
            'category' => Fields::id()->nullable(),
            'country' => Fields::text(100)->nullable(),
            'city' => Fields::text(100)->nullable(),
            'status' => Fields::text(32)->nullable()->in(['active', 'closed', 'archived', 'expired', 'draft', 'paused']),
            'moderation_status' => Fields::text(32)->nullable()->in(['approved', 'hidden', 'rejected', 'corrections_requested']),
            'sort' => Fields::text(32)->sometimes()->in(['id', 'title', 'created_at', 'status']),
            'direction' => Fields::text(4)->sometimes()->in(['asc', 'desc']),
        ];
    }
}
