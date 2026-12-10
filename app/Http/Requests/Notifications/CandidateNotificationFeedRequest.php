<?php

namespace App\Http\Requests\Notifications;

use SanderMuller\FluentValidation\FluentRule;

final class CandidateNotificationFeedRequest extends NotificationFeedRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'unread' => FluentRule::boolean()->sometimes(),
        ];
    }

    public function onlyUnread(): bool
    {
        return (bool) $this->validated('unread', false);
    }
}
