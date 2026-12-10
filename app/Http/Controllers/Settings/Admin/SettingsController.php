<?php

namespace App\Http\Controllers\Settings\Admin;

use App\Actions\Settings\UpdatePlatformSettings;
use App\Http\Requests\Settings\UpdatePlatformSettingsRequest;
use App\Http\Resources\Settings\PlatformSettingsResource;
use App\Models\Settings\PlatformSetting;

final class SettingsController
{
    public function show(): PlatformSettingsResource
    {
        return new PlatformSettingsResource(PlatformSetting::resolved());
    }

    public function update(UpdatePlatformSettingsRequest $request, UpdatePlatformSettings $settings): PlatformSettingsResource
    {
        return new PlatformSettingsResource($settings->handle($request->user(), $request->validated()));
    }
}
