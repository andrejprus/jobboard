<?php

namespace App\Http\Resources\Companies\Admin;

use App\Enums\Companies\CompanyVerificationStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CompanyAdminResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'website' => $this->website,
            'owner_id' => $this->user_id,
            'owner_name' => $this->whenLoaded('user', fn ($user) => $user->name, null),
            'legal_name' => $this->legal_name,
            'registration_number' => $this->registration_number,
            'country' => $this->country,
            'legal_address' => $this->legal_address,
            'industry' => $this->industry,
            'size' => $this->size,
            'verification_status' => ($this->verification_status ?? CompanyVerificationStatus::fromVerifiedFlag($this->verified_at !== null))->value,
            'verification_note' => $this->verification_note,
            'verified_at' => $this->verified_at?->toISOString(),
            'publishing_restricted' => (bool) $this->publishing_restricted,
            'active_jobs_count' => $this->whenCounted('active_jobs', fn ($count) => (int) $count),
            'applications_count' => $this->whenCounted('applications', fn ($count) => (int) $count),
            'hires_count' => $this->whenCounted('hires', fn ($count) => (int) $count),
            'reports_count' => $this->whenCounted('reports', fn ($count) => (int) $count),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
