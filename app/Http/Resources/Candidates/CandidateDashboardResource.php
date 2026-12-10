<?php

namespace App\Http\Resources\Candidates;

use App\Http\Resources\Applications\Candidate\ApplicationResource;
use App\Http\Resources\JobOffers\Candidate\OfferSummaryResource;
use App\Http\Resources\Jobs\Candidate\DiscoveryJobResource;
use App\Http\Resources\SavedSearches\Candidate\SavedSearchResource;
use App\Http\Resources\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

final class CandidateDashboardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = $this->resource;

        return [
            'completion' => Arr::only($data['completion'], ['percent', 'missing']),
            'recommendations_enabled' => $data['recommendations_enabled'],
            'resume_guidance' => $data['resume_guidance'],
            'stats' => Arr::only($data['stats'], [
                'applications', 'active_applications', 'in_review', 'interviews', 'unread_messages', 'favorites', 'recommendations',
                'saved_matches', 'resumes', 'open_offers', 'unread_notifications', ...CandidateStatisticsResource::FIELDS,
            ]),
            'latest_applications' => ApplicationResource::collection($data['latest_applications']),
            'recommendations' => DiscoveryJobResource::collection($data['recommendations']),
            'favorites' => DiscoveryJobResource::collection($data['favorites']),
            'saved_matches' => DiscoveryJobResource::collection($data['saved_matches']),
            'saved_searches' => SavedSearchResource::collection($data['saved_searches']),
            'application_invitations' => $data['application_invitations']->map(fn ($entry) => [
                ...$entry->only(['id', 'slug', 'title']),
                'company' => $entry->company->name,
                'vacancy' => new DiscoveryJobResource($entry),
            ])->all(),
            'interview_invitations' => $data['interview_invitations']->map(fn ($entry) => [
                'id' => $entry->id,
                'starts_at' => ApiDate::iso($entry->starts_at),
                'job' => $entry->job,
                'company' => $entry->company,
            ])->all(),
            'latest_offers' => OfferSummaryResource::collection($data['latest_offers']),
            'recent_notifications' => $data['recent_notifications']->map(fn ($entry) => [
                'id' => $entry->id,
                'title' => $entry->title,
                'read_at' => ApiDate::iso($entry->read_at),
                'created_at' => ApiDate::iso($entry->created_at),
            ])->all(),
        ];
    }
}
