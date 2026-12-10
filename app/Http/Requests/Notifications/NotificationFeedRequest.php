<?php

namespace App\Http\Requests\Notifications;

use App\Enums\Notifications\NotificationCategory;
use App\Http\Requests\Support\FeedCursor;
use App\Http\Requests\Support\PageRequest;
use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

class NotificationFeedRequest extends PageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'pagination' => FluentRule::field()->nullable()->in(['cursor'])->prohibits('page'),
            'cursor' => FeedCursor::rule($this->cursorFields())->prohibits('page'),
            'limit' => Fields::perPage()->nullable()->prohibits('page'),
            'unread' => FluentRule::boolean()->sometimes(),
            'category' => FluentRule::field()->enum(NotificationCategory::class),
        ];
    }

    public function usesCursor(): bool
    {
        return $this->validated('pagination') === 'cursor' || $this->validated('cursor') !== null || $this->validated('limit') !== null;
    }

    public function limit(int $default): int
    {
        return (int) $this->validated('limit', $default);
    }

    public function onlyUnread(): bool
    {
        return (bool) $this->validated('unread', false);
    }

    public function category(): ?NotificationCategory
    {
        return NotificationCategory::tryFrom($this->validated('category') ?? '');
    }

    protected function cursorFields(): array
    {
        return ['id' => FeedCursor::positiveId(...)];
    }
}
