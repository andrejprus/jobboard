<?php

namespace App\Http\Resources\CompanyTeams;

use App\Models\CompanyTeams\CompanyMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CompanyMember */
final class OwnTeamProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource->only(CompanyMember::SELF_PROFILE_FIELDS);
    }
}
