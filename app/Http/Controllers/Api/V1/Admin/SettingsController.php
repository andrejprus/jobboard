<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\PlatformSetting;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class SettingsController
{
    public function show(): JsonResponse
    {
        return response()->json(['data' => PlatformSetting::resolved()]);
    }

    public function update(Request $request, AuditLogger $audit): JsonResponse
    {
        $validated = $request->validate(PlatformSetting::schema()->rules());

        DB::transaction(function () use ($request, $validated, $audit) {
            $previous = array_intersect_key(PlatformSetting::resolved(), $validated);

            foreach ($validated as $key => $value) {
                PlatformSetting::set($key, $value, $request->user());
            }

            $audit->record('platform.settings_updated', null, ['before' => $previous, 'after' => $validated]);
        }, 3);

        return $this->show();
    }
}
