<?php

namespace App\Http\Controllers\Api\V1\Candidate;

use App\Models\UserSetting;
use App\Support\Cabinets\Cabinet;
use App\Support\Candidates\CandidatePrivacy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class SettingsController
{
    private const SETTINGS = ['notify_application_updates', 'notify_messages'];

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => Arr::only(UserSetting::resolve($request->user()), self::SETTINGS)]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate(Arr::only(UserSetting::schema(Cabinet::Candidate)->rules(), self::SETTINGS));

        return response()->json(['data' => DB::transaction(
            fn () => Arr::only(UserSetting::store($request->user(), $data), self::SETTINGS),
            attempts: 3,
        )]);
    }

    public function privacy(Request $request): JsonResponse
    {
        return response()->json(['data' => CandidatePrivacy::read($request->user())]);
    }

    public function updatePrivacy(Request $request): JsonResponse
    {
        return response()->json(['data' => CandidatePrivacy::update($request->user(), $request->validate(CandidatePrivacy::rules()))]);
    }
}
