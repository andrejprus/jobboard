<?php

namespace App\Http\Resources\Jobs;

use App\Models\Jobs\JobListing;
use App\Models\Skills\Skill;
use App\Support\Jobs\ScreeningQuestions;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin JobListing
 */
class JobResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $form = $this->resource->relationLoaded('jobFormDetails') ? $this->jobFormDetails?->publicProjection($this->description) : null;
        $questions = $this->screening_questions ?? [];

        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'description' => $this->description,
            'country' => $this->country,
            'city' => $this->city,
            'currency' => $this->currency,
            'location' => $this->location,
            'salary_range' => $this->salary_range,
            'screening_questions' => $form !== null ? ScreeningQuestions::publicDefinition($questions) : $questions,
            'screening_key' => $questions ? $this->resource->screeningKey() : null,
            'form' => $this->when($form !== null, $form),
            'status' => $this->status,
            'created_at' => $this->created_at?->diffForHumans(),
            'posted_at' => $this->created_at?->toIso8601String(),
            'company' => [
                'id' => $this->company->id,
                'name' => $this->company->name,
                'slug' => $this->company->slug,
                'logo' => $this->company->logo,
                'website' => $this->company->website,
                'description' => $this->company->description,
            ],
            'category' => $this->category?->name,
            'category_id' => $this->category_id,
            'type' => $this->jobType?->name,
            'job_type_id' => $this->job_type_id,
            'skills' => $this->whenLoaded('skills', fn () => $this->skills
                ->map(fn (Skill $skill) => ['id' => $skill->id, 'name' => $skill->name])
                ->values()
                ->all()),
        ];
    }
}
