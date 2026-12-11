<?php

namespace App\Actions\Messaging;

use App\Models\Messaging\Conversation;
use App\Models\Messaging\Message;
use App\Models\Users\User;
use App\Services\Messaging\ChatContext;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Pagination\CursorPaginator;

final class ReadConversation
{
    /** @return CursorPaginator<int, Message> */
    public function paginate(User $viewer, Conversation $conversation, int $limit, ?string $cursor): CursorPaginator
    {
        $page = $this->messages($conversation)->oldest()->oldest('id')->cursorPaginate($limit, cursor: $cursor);
        $this->markRead($viewer->id, $conversation, $page->getCollection());

        return $page;
    }

    /** @return array{Collection<int, Message>, array, array} */
    public function history(User $viewer, Conversation $conversation, ?int $before, ?int $after, int $limit): array
    {
        $messages = $this->messages($conversation, showOwnNonce: true)
            ->when($before !== null, fn ($query) => $query->where((new Message)->qualifyColumn('id'), '<', $before))
            ->when($after !== null, fn ($query) => $query->where((new Message)->qualifyColumn('id'), '>', $after)->oldest((new Message)->qualifyColumn('id')), fn ($query) => $query->latest((new Message)->qualifyColumn('id')))
            ->limit($limit + 1)->get();
        $more = $messages->count() > $limit;
        $messages = $messages->take($limit);
        if ($after === null) {
            $messages = $messages->reverse();
        }

        $firstUnread = $messages->first(fn (Message $message) => (int) $message->sender_id !== (int) $viewer->id && $message->read_at === null)?->id;
        $this->markRead($viewer->id, $conversation, $messages);

        return [
            $messages->values(),
            [
                'older_before' => $after === null && $more ? $messages->first()?->id : null,
                'has_more_after' => $after !== null && $more,
                'next_after' => $messages->last()?->id ?? $after,
                'unread_count' => $conversation->messages()->where('sender_id', '!=', $viewer->id)->whereNull('read_at')->count(),
                'first_unread_id' => $firstUnread,
            ],
            ChatContext::for($viewer, $conversation),
        ];
    }

    /** @return HasMany<Message, Conversation> */
    private function messages(Conversation $conversation, bool $showOwnNonce = false): HasMany
    {
        $fields = ['id', 'conversation_id', 'sender_id', 'content', 'created_at', 'updated_at', 'read_at'];
        if ($showOwnNonce) {
            $fields[] = 'client_nonce';
        }

        return $conversation->messages()->select($fields)
            ->with(['sender:id,name', 'attachments:id,message_id,name,mime,size_bytes,position']);
    }

    /** @param Collection<int, Message> $messages */
    private function markRead(int $viewer, Conversation $conversation, Collection $messages): void
    {
        if ($messages->isEmpty()) {
            return;
        }
        $when = now();
        $conversation->messages()->where('sender_id', '!=', $viewer)->where((new Message)->qualifyColumn('id'), '<=', $messages->max('id'))
            ->whereNull('read_at')->update(['read_at' => $when]);

        foreach ($messages as $message) {
            if ((int) $message->sender_id !== $viewer && $message->read_at === null) {
                $message->read_at = $when;
            }
        }
    }
}
