<?php

namespace App\Http\Resources\Companies\Public;

use App\Models\Companies\Company;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Company */
class CompanyListResource extends JsonResource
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
            'jobs_count' => $this->whenCounted('jobs'),
        ];
    }
}
