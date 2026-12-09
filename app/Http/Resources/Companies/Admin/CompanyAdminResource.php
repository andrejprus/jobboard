<?php

namespace App\Http\Resources\Companies\Admin;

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
            'owner_name' => $this->user?->name,
            'legal_name' => $this->legal_name,
            'registration_number' => $this->registration_number,
            'country' => $this->country,
            'legal_address' => $this->legal_address,
            'industry' => $this->industry,
            'size' => $this->size,
            'verification_status' => $this->verification_status ?? ($this->verified_at ? 'verified' : 'pending'),
            'verification_note' => $this->verification_note,
            'verified_at' => $this->verified_at?->toISOString(),
            'publishing_restricted' => (bool) $this->publishing_restricted,
            'active_jobs_count' => (int) $this->active_jobs_count,
            'applications_count' => (int) $this->applications_count,
            'hires_count' => (int) $this->hires_count,
            'reports_count' => (int) $this->reports_count,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
