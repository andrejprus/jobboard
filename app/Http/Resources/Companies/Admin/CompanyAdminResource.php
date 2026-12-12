<?php

namespace App\Http\Resources\Companies\Admin;

use App\Models\Companies\Company;
use App\Enums\Companies\CompanyVerificationStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Company */
final class CompanyAdminResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $profile = $this->whenLoaded('publicProfile', default: null);
        $review = $this->whenLoaded('adminReview', default: null);
        $verification = CompanyVerificationStatus::tryFrom($review->status ?? '')
            ?? CompanyVerificationStatus::fromVerifiedFlag($this->verified_at !== null);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'website' => $this->website,
            'owner_id' => $this->user_id,
            'owner_name' => $this->whenLoaded('user', fn ($user) => $user->name, null),
            'legal_name' => $profile?->legal_name,
            'registration_number' => $profile?->registration_number,
            'country' => $profile?->country,
            'legal_address' => $profile?->legal_address,
            'industry' => $profile?->industry,
            'size' => $profile?->size,
            'company_status' => $this->company_status->value,
            'verification_status' => $verification->value,
            'verification_note' => $review?->note,
            'verified_at' => $this->verified_at?->toISOString(),
            'publishing_restricted' => (bool) $review?->publishing_restricted,
            'active_jobs_count' => $this->whenCounted('active_jobs', fn ($count) => (int) $count),
            'applications_count' => $this->whenCounted('applications', fn ($count) => (int) $count),
            'hires_count' => $this->whenCounted('hires', fn ($count) => (int) $count),
            'reports_count' => $this->whenCounted('reports', fn ($count) => (int) $count),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
