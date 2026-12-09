<?php

namespace App\Http\Controllers\Settings;

use App\Models\Settings\PlatformSetting;
use Illuminate\Http\JsonResponse;

class PlatformPublicSettingsController
{
    public function __invoke(): JsonResponse
    {
        return response()->json(['data' => ['maintenance_banner' => PlatformSetting::get('maintenance_banner')]]);
    }
}
