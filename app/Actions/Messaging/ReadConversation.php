<?php

namespace App\Actions\Messaging;

use App\Models\Messaging\Conversation;
use App\Models\Messaging\Message;
use App\Models\Users\User;
use App\Services\Messaging\ChatContext;
use Illuminate\Database\Eloquent\Collection;

final class ReadConversation
{
    /** @return Collection<int, Message> */
    public function all(User $viewer, Conversation $conversation): Collection
    {
        $messages = $conversation->messages()->with(Message::DELIVERY_RELATIONS)->oldest()->oldest('id')->get();
        $this->markRead($viewer->id, $conversation, $messages);

        return $messages;
    }

    /** @return array{Collection<int, Message>, array, array} */
    public function history(User $viewer, Conversation $conversation, ?int $before, ?int $after, int $limit): array
    {
        $messages = $conversation->messages()->with(Message::DELIVERY_RELATIONS)
            ->when($before !== null, fn ($query) => $query->where('messages.id', '<', $before))
            ->when($after !== null, fn ($query) => $query->where('messages.id', '>', $after)->oldest('messages.id'), fn ($query) => $query->latest('messages.id'))
            ->limit($limit + 1)->get();
        $more = $messages->count() > $limit;
        $messages = $messages->take($limit);
        if ($after === null) {
            $messages = $messages->reverse();
        }

        $this->markRead($viewer->id, $conversation, $messages);

        return [
            $messages->values(),
            [
                'older_before' => $after === null && $more ? $messages->first()?->id : null,
                'has_more_after' => $after !== null && $more,
                'next_after' => $messages->last()?->id ?? $after,
                'unread_count' => $conversation->messages()->where('sender_id', '!=', $viewer->id)->whereNull('read_at')->count(),
            ],
            ChatContext::for($viewer, $conversation),
        ];
    }

    /** @param Collection<int, Message> $messages */
    private function markRead(int $viewer, Conversation $conversation, Collection $messages): void
    {
        if ($messages->isEmpty()) {
            return;
        }
        $when = now();
        $conversation->messages()->where('sender_id', '!=', $viewer)->where('messages.id', '<=', $messages->max('id'))
            ->whereNull('read_at')->update(['read_at' => $when]);

        foreach ($messages as $message) {
            if ((int) $message->sender_id !== $viewer && $message->read_at === null) {
                $message->read_at = $when;
            }
        }
    }
}
