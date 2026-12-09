<?php

namespace App\Http\Controllers\Settings\Candidate;

use App\Http\Requests\Settings\UpdateCandidatePrivacyRequest;
use App\Http\Requests\Settings\UpdateCandidateSettingsRequest;
use App\Services\Settings\AccountSettings;
use App\Services\Settings\CandidatePrivacy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingsController
{
    public function show(Request $request, AccountSettings $settings): JsonResponse
    {
        return response()->json(['data' => $settings->read($request->user())]);
    }

    public function update(UpdateCandidateSettingsRequest $request, AccountSettings $settings): JsonResponse
    {
        return response()->json(['data' => $settings->update($request->user(), $request->validated())]);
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
