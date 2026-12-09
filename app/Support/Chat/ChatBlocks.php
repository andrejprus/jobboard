<?php

namespace App\Support\Chat;

use Illuminate\Support\Facades\DB;

final class ChatBlocks
{
    public static function state(int $actor, int $contact): array
    {
        $rows = DB::table('chat_contact_blocks')->where(function ($query) use ($actor, $contact) {
            $query->where(['blocker_id' => $actor, 'blocked_id' => $contact])
                ->orWhere(['blocker_id' => $contact, 'blocked_id' => $actor]);
        })->pluck('blocker_id');

        return [
            'blocked_by_me' => $rows->contains($actor),
            'blocked_by_contact' => $rows->contains($contact),
        ];
    }

    public static function put(int $actor, int $contact, bool $blocked): void
    {
        $condition = ['blocker_id' => $actor, 'blocked_id' => $contact];
        if ($blocked) {
            DB::table('chat_contact_blocks')->insertOrIgnore([...$condition, 'created_at' => now()]);
        } else {
            DB::table('chat_contact_blocks')->where($condition)->delete();
        }
    }
}
