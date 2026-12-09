<?php

namespace App\Http\Resources\Notifications;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\LengthAwarePaginator;

final class NotificationPageResource extends JsonResource
{
    public function __construct(private readonly LengthAwarePaginator $page, private readonly int $unread)
    {
        parent::__construct($page);
    }

    public function toArray(Request $request): array
    {
        return [
            'data' => $this->page->items(),
            'meta' => [
                'current_page' => $this->page->currentPage(),
                'last_page' => $this->page->lastPage(),
                'total' => $this->page->total(),
                'unread' => $this->unread,
            ],
        ];
    }
}
