<?php

namespace App\Http\Resources\Applications\Candidate;

use App\Models\Applications\Application;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Application
 *
 * @property-read string $api_status
 * @property-read string $api_public_status
 * @property-read string|null $api_updated_at
 * @property-read bool $api_job_available
 * @property-read bool $api_can_withdraw
 */
class ApplicationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $historyView = $request->routeIs('audience.candidate.applications.index', 'audience.candidate.applications.show', 'audience.candidate.applications.withdraw');
        $showStatus = $historyView || $request->routeIs('audience.candidate.dashboard');

        return [
            'id' => $this->id,
            'status' => $this->api_status,
            'public_status' => $this->when($showStatus, $this->api_public_status),
            'updated_at' => $this->when($showStatus, $this->api_updated_at),
            'job_available' => $this->when($showStatus, $this->api_job_available),
            'job' => $this->whenLoaded('job', fn ($job) => [
                'id' => $job->id,
                'title' => $job->title,
                'slug' => $job->slug,
                'location' => $job->location,
                'company' => $job->relationLoaded('company') ? $job->company?->only(['id', 'name']) : null,
            ], null),
            'cover_letter' => $this->cover_letter,
            'cover_letter_document' => $this->when(
                $historyView || $request->routeIs('audience.candidate.privacy.requests.export'),
                fn () => $this->cover_letter_document,
            ),
            'answers' => $this->screening_answers ?? [],
            'resume' => $this->api_has_resume ? $this->resume() : null,
            'created_at' => $this->created_at?->toIso8601String(),
            'history' => $this->whenLoaded('public_history', fn ($history) => $history->map(
                fn (array $entry) => [...$entry, 'status' => $entry['status']->value],
            ), []),
            'public_timeline' => $this->when($historyView, fn () => $this->whenLoaded('candidate_timeline', default: [])),
            'interviews' => $this->whenLoaded('candidate_interviews', fn ($interviews) => $interviews->map(fn ($interview) => [
                'id' => $interview->id,
                'status' => $interview->status->value,
                'starts_at' => $interview->starts_at->toIso8601String(),
            ])),
            'conversations' => $this->whenLoaded('participant_conversations', fn ($threads) => $threads->map(fn ($thread) => [
                'id' => $thread->id,
                'contact' => $thread->relationLoaded('employer') ? $thread->employer?->name : null,
            ]), []),
            'can_withdraw' => $this->api_can_withdraw,
        ];
    }

    private function resume(): array
    {
        $version = $this->relationLoaded('sent_version') ? $this->getRelation('sent_version') : null;

        return [
            'version' => $version?->version,
            'name' => $version?->original_name,
            'download_url' => route('audience.candidate.application-resume', ['application' => $this->id], absolute: false),
        ];
    }
}
