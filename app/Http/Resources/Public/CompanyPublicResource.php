<?php

namespace App\Http\Resources\Public;

use App\Http\Resources\JobResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompanyPublicResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'website' => $this->website,
            'logo' => $this->logo,
            'verified' => $this->verified_at !== null,
            'profile' => $this->whenLoaded('publicProfile', fn () => $this->publicProfile?->only([
                'industry', 'size', 'employee_count', 'founded_year', 'social_links', 'cover_url', 'office_photos',
                'history', 'mission', 'culture', 'work_conditions', 'benefits', 'development', 'hiring_process',
            ])),
            'jobs_count' => $this->whenCounted('jobs'),
            'jobs' => JobResource::collection($this->whenLoaded('jobs')),
        ];
    }
}
