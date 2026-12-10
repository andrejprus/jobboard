<?php

namespace App\Http\Resources\Users\Candidate;

use App\Http\Resources\Applications\Candidate\ApplicationResource;
use App\Http\Resources\CandidateProfiles\Candidate\ProfileEntryResource;
use App\Http\Resources\JobOffers\Candidate\RecruitmentOfferResource;
use App\Http\Resources\Resumes\Candidate\ResumeResource;
use App\Http\Resources\SavedSearches\Candidate\SavedSearchResource;
use App\Http\Resources\Settings\CandidatePrivacyResource;
use App\Http\Resources\Support\ApiDate;
use App\Models\JobOffers\RecruitmentOffer;
use App\Support\CandidateProfiles\ProfileInput;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;
use Traversable;

final class AccountExportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = $this->resource;

        return [
            'account' => $data['account']->only(['id', 'name', 'email', 'created_at', 'email_verified_at']),
            'profile' => ProfileInput::profileProjection($data['profile']),
            'skills' => $data['skills'],
            'profile_entries' => $this->resources($data['profile_entries'], ProfileEntryResource::class, $request),
            'resumes' => $this->resources($data['resumes'], ResumeResource::class, $request),
            'applications' => $this->resources($data['applications'], ApplicationResource::class, $request),
            'job_offers' => $this->offers($data['job_offers'], $request),
            'favorite_job_ids' => $data['favorite_job_ids'],
            'saved_searches' => $this->resources($data['saved_searches'], SavedSearchResource::class, $request),
            'privacy' => (new CandidatePrivacyResource($data['privacy']))->resolve($request),
            'notifications' => $this->stream($data['notifications'], ['title', 'message', 'read_at', 'created_at']),
            'messages_sent' => $this->stream($data['messages_sent'], ['conversation_id', 'content', 'created_at']),
            'recorded_activity' => $this->stream($data['recorded_activity'], ['company_id', 'kind', 'subject_id', 'created_at']),
        ];
    }

    /** @param  class-string<JsonResource>  $resource */
    private function resources(iterable $rows, string $resource, Request $request): Traversable
    {
        foreach ($rows as $item) {
            yield (new $resource($item))->resolve($request);
        }
    }

    /** @param  iterable<RecruitmentOffer>  $rows */
    private function offers(iterable $rows, Request $request): Traversable
    {
        foreach ($rows as $offer) {
            yield ['application_id' => $offer->application_id, ...(new RecruitmentOfferResource($offer))->resolve($request)];
        }
    }

    private function stream(Traversable $rows, array $fields): Traversable
    {
        foreach ($rows as $item) {
            $item['created_at'] = ApiDate::iso($item['created_at']);
            if (array_key_exists('read_at', $item)) {
                $item['read_at'] = ApiDate::iso($item['read_at']);
            }

            yield Arr::only($item, $fields);
        }
    }
}
