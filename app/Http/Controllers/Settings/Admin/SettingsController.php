<?php

namespace App\Http\Controllers\Settings\Admin;

use App\Actions\Settings\UpdatePlatformSettings;
use App\Http\Requests\Settings\UpdatePlatformSettingsRequest;
use App\Http\Resources\Settings\PlatformSettingsResource;
use App\Http\Resources\Settings\SystemDatasetStatusResource;
use App\Models\Settings\PlatformSetting;
use App\Queries\Settings\SystemDatasetStatus;

final class SettingsController
{
    public function show(): PlatformSettingsResource
    {
        return new PlatformSettingsResource(PlatformSetting::resolved());
    }

    public function update(UpdatePlatformSettingsRequest $request, UpdatePlatformSettings $settings): PlatformSettingsResource
    {
        return new PlatformSettingsResource($settings->handle(
            $request->user(), $request->safe()->except('revision'), $request->validated('revision'),
        ));
    }

    public function systemData(SystemDatasetStatus $status): SystemDatasetStatusResource
    {
        return new SystemDatasetStatusResource($status->read());
    }
}
