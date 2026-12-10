<?php

namespace App\Http\Resources\Companies\Public;

use App\Http\Resources\Support\UnwrappedResource;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

final class LegacyCompanyPageResource extends UnwrappedResource
{
    public function __construct(private readonly LengthAwarePaginator $page)
    {
        parent::__construct($page);
    }

    public function toArray(Request $request): array
    {
        return [
            'current_page' => $this->page->currentPage(),
            'data' => CompanyListResource::collection($this->page->getCollection()),
            'first_page_url' => $this->page->url(1),
            'from' => $this->page->firstItem(),
            'last_page' => $this->page->lastPage(),
            'last_page_url' => $this->page->url($this->page->lastPage()),
            'links' => $this->page->linkCollection(),
            'next_page_url' => $this->page->nextPageUrl(),
            'path' => $this->page->path(),
            'per_page' => $this->page->perPage(),
            'prev_page_url' => $this->page->previousPageUrl(),
            'to' => $this->page->lastItem(),
            'total' => $this->page->total(),
        ];
    }
}
