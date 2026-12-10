<?php

namespace App\Http\Resources\Candidates\Admin;

use App\Http\Resources\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CandidateAdminResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'category' => $this->profile_category,
            'status' => $this->isBlocked() ? 'blocked' : ($this->profile_hidden ? 'hidden' : 'active'),
            'visibility' => $this->profile_visibility,
            'completion_percent' => $this->profile_completion_percent,
            'resume_count' => (int) $this->resume_count,
            'applications_count' => (int) $this->applications_count,
            'reports_count' => (int) $this->reports_count,
            'profile_updated_at' => ApiDate::iso($this->profile_updated_at),
        ];
    }
}
