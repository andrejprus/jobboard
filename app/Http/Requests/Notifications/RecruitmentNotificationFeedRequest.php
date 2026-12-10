<?php

namespace App\Http\Requests\Notifications;

use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Http\Requests\Support\FeedCursor;

final class RecruitmentNotificationFeedRequest extends NotificationFeedRequest
{
    public function rules(): array
    {
        return [...parent::rules(), ...CompanyFilterRequest::companyRules()];
    }

    public function companyId(): ?int
    {
        return $this->safe()->nullableInteger('company_id');
    }

    protected function cursorFields(): array
    {
        return [
            'feed.created_at' => FeedCursor::timestamp(...),
            'feed.id' => static fn (mixed $value): bool => is_string($value) && preg_match('/^(application|event|task|notice)-[1-9][0-9]{0,18}$/D', $value) === 1,
        ];
    }
}
