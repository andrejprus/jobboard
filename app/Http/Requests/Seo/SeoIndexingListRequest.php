<?php

namespace App\Http\Requests\Seo;

use App\Enums\Seo\IndexingStatus;
use App\Http\Requests\Support\PageRequest;
use SanderMuller\FluentValidation\FluentRule;

final class SeoIndexingListRequest extends PageRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'status' => FluentRule::enum(IndexingStatus::class)->sometimes()];
    }

    public function statusFilter(): ?IndexingStatus
    {
        return $this->safe()->enum('status', IndexingStatus::class);
    }

    public function attributes(): array
    {
        return ['status' => __('seo_admin.fields.status')];
    }
}
