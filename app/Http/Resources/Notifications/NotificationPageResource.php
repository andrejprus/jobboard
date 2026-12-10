<?php

namespace App\Http\Resources\Notifications;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;

final class NotificationPageResource extends AnonymousResourceCollection
{
    public function __construct(LengthAwarePaginator|CursorPaginator $page, private readonly int $unread)
    {
        parent::__construct($page, NotificationResource::class);
    }

    public function paginationInformation(Request $request, array $paginated, array $default): array
    {
        if ($this->resource instanceof CursorPaginator) {
            return ['meta' => [
                'next_cursor' => $paginated['next_cursor'],
                'prev_cursor' => $paginated['prev_cursor'],
                'per_page' => $paginated['per_page'],
                'unread' => $this->unread,
            ]];
        }

        return ['meta' => [
            'current_page' => $paginated['current_page'],
            'last_page' => $paginated['last_page'],
            'total' => $paginated['total'],
            'unread' => $this->unread,
        ]];
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->header('Cache-Control', 'private, no-store');
    }
}
