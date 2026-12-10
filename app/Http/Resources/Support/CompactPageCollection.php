<?php

namespace App\Http\Resources\Support;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;

final class CompactPageCollection extends AnonymousResourceCollection
{
    public function __construct(LengthAwarePaginator $page, string $resource, private readonly bool $includeTotal = true)
    {
        parent::__construct($page, $resource);
    }

    public function paginationInformation(Request $request, array $paginated, array $default): array
    {
        $meta = [
            'current_page' => $paginated['current_page'],
            'last_page' => $paginated['last_page'],
        ];
        if ($this->includeTotal) {
            $meta['total'] = $paginated['total'];
        }

        return ['meta' => $meta];
    }
}
