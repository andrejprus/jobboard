<?php

namespace App\Http\Controllers\Api\V1\Candidate;

use App\Http\Requests\Candidate\UpdateCandidatePrivacyRequest;
use App\Http\Requests\Candidate\UpdateCandidateSettingsRequest;
use App\Models\UserSetting;
use App\Support\Candidates\CandidatePrivacy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class SettingsController
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => Arr::only(UserSetting::resolve($request->user()), UpdateCandidateSettingsRequest::FIELDS)]);
    }

    public function update(UpdateCandidateSettingsRequest $request): JsonResponse
    {
        $data = $request->validated();

        return response()->json(['data' => DB::transaction(
            fn () => Arr::only(UserSetting::store($request->user(), $data), UpdateCandidateSettingsRequest::FIELDS),
            attempts: 3,
        )]);
    }

    public function privacy(Request $request): JsonResponse
    {
        return response()->json(['data' => CandidatePrivacy::read($request->user())]);
    }

    public function updatePrivacy(UpdateCandidatePrivacyRequest $request): JsonResponse
    {
        return response()->json(['data' => CandidatePrivacy::update($request->user(), $request->validated())]);
    }
}
