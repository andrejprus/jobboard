<?php

namespace App\Http\Controllers\Settings\Admin;

use App\Actions\Settings\UpdatePlatformSettings;
use App\Http\Requests\Settings\UpdatePlatformSettingsRequest;
use App\Models\Settings\PlatformSetting;
use Illuminate\Http\JsonResponse;

final class SettingsController
{
    public function show(): JsonResponse
    {
        return response()->json(['data' => PlatformSetting::resolved()]);
    }

    public function update(UpdatePlatformSettingsRequest $request, UpdatePlatformSettings $settings): JsonResponse
    {
        return response()->json(['data' => $settings->handle($request->user(), $request->validated())]);
    }
}
