<?php

namespace App\Services\Messaging;

use App\Models\Messaging\ChatContactBlock;
use App\Models\Messaging\Conversation;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Builder;

final class ChatBlocks
{
    /** @param list<int> $contacts @return list<int> */
    public static function blockedContacts(int $actor, array $contacts): array
    {
        return ChatContactBlock::query()
            ->where(fn (Builder $query) => $query->where('blocker_id', $actor)->whereIn('blocked_id', $contacts))
            ->orWhere(fn (Builder $query) => $query->where('blocked_id', $actor)->whereIn('blocker_id', $contacts))
            ->get(['blocker_id', 'blocked_id'])
            ->map(static fn (ChatContactBlock $block): int => (int) (
                (int) $block->blocker_id === $actor ? $block->blocked_id : $block->blocker_id
            ))->unique()->values()->all();
    }

    public static function state(int $actor, int $contact): array
    {
        $rows = ChatContactBlock::query()->where(function (Builder $query) use ($actor, $contact) {
            $query->where(['blocker_id' => $actor, 'blocked_id' => $contact])
                ->orWhere(['blocker_id' => $contact, 'blocked_id' => $actor]);
        })->pluck('blocker_id');

        return [
            'blocked_by_me' => $rows->contains($actor),
            'blocked_by_contact' => $rows->contains($contact),
        ];
    }

    public function change(User $actor, Conversation $conversation, bool $blocked): array
    {
        $contact = ChatAccess::contact($actor, $conversation);
        self::put($actor->id, $contact->id, $blocked);
        $blocks = self::state($actor->id, $contact->id);

        return [
            'blocked_by_me' => $blocks['blocked_by_me'],
            'sending_allowed' => ChatAccess::sendingAllowed($actor, $conversation, $blocks),
        ];
    }

    private static function put(int $actor, int $contact, bool $blocked): void
    {
        $condition = ['blocker_id' => $actor, 'blocked_id' => $contact];
        if ($blocked) {
            ChatContactBlock::query()->insertOrIgnore([...$condition, 'created_at' => now()]);
        } else {
            ChatContactBlock::query()->where($condition)->delete();
        }
    }
}
