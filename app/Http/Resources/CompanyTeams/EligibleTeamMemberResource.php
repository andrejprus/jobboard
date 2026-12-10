<?php

namespace App\Http\Resources\CompanyTeams;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class EligibleTeamMemberResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'name' => $this->name];
    }
}
