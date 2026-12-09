<?php

namespace App\Http\Resources\AtsPipeline;

use App\Http\Resources\Applications\Employer\ApplicationEmployerResource;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PipelineResource extends JsonResource
{
    public function __construct(array $board, private readonly RecruitmentScope $scope)
    {
        parent::__construct($board);
    }

    public function toArray(Request $request): array
    {
        ['stages' => $stages, 'counts' => $counts, 'cards' => $cards, 'page' => $page] = $this->resource;

        return [
            'data' => $stages->map(fn (array $stage) => [
                ...$stage,
                'count' => (int) $counts->get($stage['key'], 0),
                'applications' => ApplicationEmployerResource::collection($cards->get($stage['key'], collect()))->resolve($request),
            ]),
            'meta' => [
                'can_manage_stages' => $this->scope->can(CompanyAccess::STAGES_MANAGE),
                'can_move_cards' => $this->scope->can(CompanyAccess::APPLICATIONS_MANAGE),
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ];
    }
}
