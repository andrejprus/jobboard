<?php

namespace App\Http\Controllers\CandidateProfiles\Candidate;

use App\Http\Requests\CandidateProfiles\UpdateWorkPreferencesRequest;
use App\Http\Resources\CandidateProfiles\Candidate\WorkPreferencesResource;
use App\Services\CandidateProfiles\WorkPreferences;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class WorkPreferencesController
{
    public function __construct(private readonly WorkPreferences $preferences) {}

    public function show(Request $request): JsonResponse
    {
        return $this->response($this->preferences->read($request->user()));
    }

    public function update(UpdateWorkPreferencesRequest $request): JsonResponse
    {
        return $this->response($this->preferences->update($request->user(), $request->validated()));
    }

    private function response(array $data): JsonResponse
    {
        return (new WorkPreferencesResource($data, $this->preferences->places($data)))->response()
            ->header('Cache-Control', 'no-store');
    }
}
