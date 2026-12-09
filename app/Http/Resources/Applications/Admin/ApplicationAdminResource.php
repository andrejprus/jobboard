<?php

namespace App\Http\Resources\Applications\Admin;

use App\Services\Applications\ApplicationDocuments;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ApplicationAdminResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'candidate_id' => $this->user_id,
            'job_id' => $this->job_id,
            'job' => $this->job?->title,
            'company' => $this->job?->company?->name,
            'status' => $this->public_status ?? $this->status,
            'has_resume' => ApplicationDocuments::isResumePath((string) $this->resume_path),
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
