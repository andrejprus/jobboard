<?php

namespace App\Http\Resources\CompanyTeams;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TeamInvitationPreviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'company' => $this->resource['company']->only(['id', 'name']),
            'role' => $this->resource['role']->value,
            'expires_at' => $this->resource['expires_at'],
        ];
    }
}
