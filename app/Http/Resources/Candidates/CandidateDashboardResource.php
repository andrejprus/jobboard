<?php

namespace App\Http\Resources\Candidates;

use App\Http\Resources\Applications\Candidate\ApplicationResource;
use App\Http\Resources\Jobs\Candidate\DiscoveryJobResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CandidateDashboardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = $this->resource;
        $data['latest_applications'] = ApplicationResource::collection($data['latest_applications'])->resolve($request);
        foreach (['recommendations', 'favorites', 'saved_matches'] as $key) {
            $data[$key] = DiscoveryJobResource::collection($data[$key])->resolve($request);
        }

        return $data;
    }
}
