<?php

namespace App\Http\Resources\CompanyTeams;

use App\Models\CompanyTeams\CompanyInvitation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TeamInvitationResource extends JsonResource
{
    private ?string $token = null;

    public function withToken(string $token): self
    {
        $this->token = $token;

        return $this;
    }

    public function toArray(Request $request): array
    {
        /** @var CompanyInvitation $invitation */
        $invitation = $this->resource;

        return [
            ...$invitation->only(['id', 'company_id', 'email']),
            'role' => $invitation->role->value,
            'status' => $invitation->status()->value,
            'expires_at' => $invitation->expires_at->toIso8601String(),
            'token' => $this->whenNotNull($this->token),
        ];
    }
}
