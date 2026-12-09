<?php

namespace App\Http\Resources\Applications\Candidate;

use App\Services\Applications\ApplicationDocuments;
use App\Services\Applications\Applications;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ApplicationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $status = Applications::publicStatus($this->resource);
        $job = $this->job;
        $version = $this->getRelation('sent_version');

        return [
            'id' => $this->id,
            'status' => $status,
            'job' => $job ? [
                'id' => $job->id,
                'title' => $job->title,
                'slug' => $job->slug,
                'location' => $job->location,
                'company' => $job->company?->only(['id', 'name']),
            ] : null,
            'cover_letter' => $this->cover_letter,
            'answers' => $this->screening_answers ?? [],
            'resume' => ApplicationDocuments::isResumePath((string) $this->resume_path) ? [
                'version' => $version?->version,
                'name' => $version?->original_name,
                'download_url' => '/api/v1/candidate/applications/'.$this->id.'/resume',
            ] : null,
            'created_at' => $this->created_at?->toIso8601String(),
            'history' => $this->public_history,
            'conversations' => $this->getRelation('participant_conversations')->map(fn ($thread) => [
                'id' => $thread->id,
                'contact' => $thread->employer?->name,
            ]),
            'can_withdraw' => Applications::canWithdraw($status),
        ];
    }
}
