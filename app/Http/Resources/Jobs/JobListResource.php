<?php

namespace App\Http\Resources\Jobs;

use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use App\Support\Jobs\ScreeningQuestions;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin JobListing */
class JobListResource extends JsonResource
{
    protected bool $includeCard = true;

    protected bool $includeUnverifiedCompany = true;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $createdAt = $this->created_at?->toIso8601String();
        $postedAt = $this->published_at?->toIso8601String() ?? $createdAt;
        $questions = $this->screening_questions ?? [];

        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'description' => $this->description,
            'country' => $this->country,
            'city' => $this->city,
            'currency' => $this->currency,
            'location' => JobCardResource::locationText($this->resource),
            'salary_range' => JobCardResource::salaryText($this->resource),
            'card' => $this->when($this->includeCard, fn () => new JobCardResource($this->resource)),
            'screening_questions' => ScreeningQuestions::publicPayload($questions, $this->preservesLegacyScreeningStrings()),
            'screening_key' => $questions ? $this->screeningKey() : null,
            'status' => $this->status?->value,
            'created_at' => $createdAt,
            'posted_at' => $postedAt,
            'company' => $this->whenLoaded('company', fn (Company $company) => (new JobCompanyResource(
                $company, $this->includeUnverifiedCompany,
            ))->resolve($request)),
            'category' => $this->whenLoaded('category', fn ($category) => $category->name, null),
            'category_id' => $this->category_id,
            'type' => $this->whenLoaded('jobType', fn ($type) => $type->name, null),
            'job_type_id' => $this->job_type_id,
            'skills' => $this->whenLoaded('skills', fn () => $this->skills
                ->map(fn (Skill $skill) => ['id' => $skill->id, 'name' => $skill->name])
                ->values()
                ->all()),
        ];
    }

    protected function preservesLegacyScreeningStrings(): bool
    {
        return true;
    }
}
