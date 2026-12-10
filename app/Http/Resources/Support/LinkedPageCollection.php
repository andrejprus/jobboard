<?php

namespace App\Http\Resources\Support;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\Paginator;
use Symfony\Component\HttpFoundation\Response;

final class LinkedPageCollection extends AnonymousResourceCollection
{
    public function __construct(private readonly Paginator $page, string $resource)
    {
        parent::__construct($page->getCollection(), $resource);
    }

    public function withResponse(Request $request, Response $response): void
    {
        $next = $this->page->nextPageUrl();
        if ($next !== null) {
            $response->headers->set('Link', '<'.$next.'>; rel="next"');
        }
    }
}
