<?php

namespace App\Http\Resources\AtsPipeline;

use App\Http\Resources\Applications\Employer\ApplicationEmployerResource;
use App\Http\Resources\Support\UnwrappedResource;
use Illuminate\Http\Request;

final class PipelineResource extends UnwrappedResource
{
    public function toArray(Request $request): array
    {
        ['stages' => $stages, 'counts' => $counts, 'cards' => $cards, 'page' => $page] = $this->resource;

        return [
            'data' => $stages->map(fn (array $stage) => [
                ...(new PipelineStageResource($stage))->resolve($request),
                'count' => (int) $counts->get($stage['key'], 0),
                'applications' => ApplicationEmployerResource::collection($cards->get($stage['key'], collect()))->resolve($request),
            ]),
            'meta' => [
                'can_manage_stages' => $this->resource['can_manage_stages'],
                'can_move_cards' => $this->resource['can_move_cards'],
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ];
    }
}
