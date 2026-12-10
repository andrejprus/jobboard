<?php

namespace App\Http\Controllers\Settings\Candidate;

use App\Http\Requests\Settings\UpdateCandidatePrivacyRequest;
use App\Http\Requests\Settings\UpdateCandidateSettingsRequest;
use App\Http\Resources\Settings\CandidatePrivacyResource;
use App\Http\Resources\Settings\CandidateSettingsResource;
use App\Services\Settings\AccountSettings;
use App\Services\Settings\CandidatePrivacy;
use Illuminate\Http\Request;

class SettingsController
{
    public function show(Request $request, AccountSettings $settings): CandidateSettingsResource
    {
        return new CandidateSettingsResource($settings->read($request->user()));
    }

    public function update(UpdateCandidateSettingsRequest $request, AccountSettings $settings): CandidateSettingsResource
    {
        return new CandidateSettingsResource($settings->update($request->user(), $request->validated()));
    }

    public function privacy(Request $request): CandidatePrivacyResource
    {
        return new CandidatePrivacyResource(CandidatePrivacy::read($request->user()));
    }

    public function updatePrivacy(UpdateCandidatePrivacyRequest $request): CandidatePrivacyResource
    {
        return new CandidatePrivacyResource(CandidatePrivacy::update($request->user(), $request->validated()));
    }
}
