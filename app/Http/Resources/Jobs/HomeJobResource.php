<?php

namespace App\Http\Resources\Jobs;

use App\Models\Jobs\JobListing;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin JobListing */
final class HomeJobResource extends JsonResource
{
    use JobOccupationFields;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            ...$this->occupationFields($request),
            'title' => $this->title,
            'slug' => $this->slug,
            'description' => mb_substr($this->description, 0, 1000),
            'location' => JobCardResource::locationText($this->resource),
            'country' => $this->country,
            'city' => $this->city,
            'currency' => $this->currency,
            'salary_range' => JobCardResource::salaryText($this->resource),
            'card' => new JobCardResource($this->resource),
            'posted_at' => ($this->published_at ?? $this->created_at)?->toIso8601String(),
            'type' => $this->whenLoaded('jobType', fn ($type) => $type->name, null),
            'company' => $this->whenLoaded('company', fn ($company) => [
                ...$company->only(['name', 'logo']), 'verified' => $company->verified_at !== null,
            ]),
        ];
    }
}
