<?php

namespace App\Http\Controllers\Api;

use App\Models\PlatformSetting;
use Illuminate\Http\JsonResponse;

class PlatformPublicSettingsController
{
    public function __invoke(): JsonResponse
    {
        return response()->json(['data' => ['maintenance_banner' => PlatformSetting::get('maintenance_banner')]]);
    }
}
