<?php

namespace App\Http\Resources\Notifications;

use App\Http\Resources\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $entry = $this->resource;
        $activity = isset($entry->subject_type);
        $notice = ! $activity || $entry->subject_type === 'notification';

        return [
            'id' => $entry->id,
            'category' => $entry->category,
            'related_id' => $this->when(isset($entry->related_id), fn () => (int) $entry->related_id),
            'related_slug' => $this->when(isset($entry->related_slug), fn () => $entry->related_slug),
            'action' => $this->when($activity, fn () => $entry->action),
            'subject_type' => $this->when($activity, fn () => $entry->subject_type),
            'subject_id' => $this->when($activity, fn () => $entry->subject_id),
            'actor' => $this->when($activity, fn () => $entry->actor),
            'actor_avatar_url' => $this->whenNotNull($entry->actor_avatar_url ?? null),
            'title' => $this->when($notice, fn () => $entry->title),
            'message' => $this->when($notice, fn () => $entry->message),
            'message_document' => $this->when($notice && isset($entry->message_document),
                fn () => json_decode($entry->message_document, true, flags: JSON_THROW_ON_ERROR)),
            'read_at' => ApiDate::iso($entry->read_at),
            'created_at' => ApiDate::iso($entry->created_at),
        ];
    }
}
