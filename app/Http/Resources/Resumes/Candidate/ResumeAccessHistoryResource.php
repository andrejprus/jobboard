<?php

namespace App\Http\Resources\Resumes\Candidate;

use App\Http\Resources\Support\UnwrappedResource;
use App\Models\Notifications\CandidateActivityEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Carbon;

final class ResumeAccessHistoryResource extends UnwrappedResource
{
    /** @param CursorPaginator<int, CandidateActivityEvent> $page */
    public function __construct(private readonly CursorPaginator $page)
    {
        parent::__construct($page);
    }

    public function toArray(Request $request): array
    {
        return [
            'data' => $this->page->getCollection()->map(fn (CandidateActivityEvent $event) => [
                'id' => $event->id,
                'company' => $event->name,
                'kind' => $event->kind,
                'created_at' => Carbon::parse($event->created_at, 'UTC')->toIso8601String(),
            ])->all(),
            'next_cursor' => $this->page->nextCursor()?->encode(),
        ];
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->header('Cache-Control', 'private, no-store');
    }
}
