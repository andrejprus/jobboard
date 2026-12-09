<?php

namespace App\Http\Resources\CompanyTeams;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CompanyTeamResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        $members = $this->resource['members'];

        return [
            'data' => TeamMemberResource::collection($members->getCollection()),
            'owner' => ['user' => $this->resource['owner']->only(['id', 'name', 'email']), 'role' => 'company_owner'],
            'roles' => $this->resource['roles'],
            'permissions' => $this->resource['permissions'],
            'meta' => ['current_page' => $members->currentPage(), 'last_page' => $members->lastPage(), 'total' => $members->total()],
        ];
    }
}
