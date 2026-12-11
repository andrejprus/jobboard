<?php

namespace App\Http\Resources\CompanyTeams;

use App\Enums\CompanyTeams\TeamMemberRole;
use App\Services\Avatars\AvatarUrls;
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
            'owner' => ['user' => AvatarUrls::identity($this->resource['owner'], ['id', 'name', 'email']), 'role' => TeamMemberRole::CompanyOwner->value],
            'can_transfer' => $this->resource['can_transfer'],
            'can_view_assignments' => $this->resource['can_view_assignments'],
            'office_options' => $this->resource['office_options'] ?? [],
            'roles' => array_column($this->resource['roles'], 'value'),
            'permissions' => $this->resource['permissions'],
            'meta' => ['current_page' => $members->currentPage(), 'last_page' => $members->lastPage(), 'total' => $members->total()],
        ];
    }
}
