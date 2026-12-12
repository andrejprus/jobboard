<?php

namespace App\Http\Resources\Candidates;

use App\Http\Resources\Support\UnwrappedResource;
use App\Models\Users\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

final class CandidateDirectoryPageResource extends UnwrappedResource
{
    /** @param LengthAwarePaginator<int, User> $page */
    public function __construct(private readonly LengthAwarePaginator $page, private readonly int $companyId)
    {
        parent::__construct($page);
    }

    public function toArray(Request $request): array
    {
        return [
            'current_page' => $this->page->currentPage(),
            'data' => $this->page->getCollection()
                ->map(fn (User $candidate) => new CandidateListResource($candidate, $this->companyId))
                ->all(),
            'first_page_url' => $this->page->url(1),
            'from' => $this->page->firstItem(),
            'last_page' => $this->page->lastPage(),
            'last_page_url' => $this->page->url($this->page->lastPage()),
            'links' => $this->page->linkCollection()->all(),
            'next_page_url' => $this->page->nextPageUrl(),
            'path' => $this->page->path(),
            'per_page' => $this->page->perPage(),
            'prev_page_url' => $this->page->previousPageUrl(),
            'to' => $this->page->lastItem(),
            'total' => $this->page->total(),
        ];
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->header('Cache-Control', 'private, no-store');
    }
}
