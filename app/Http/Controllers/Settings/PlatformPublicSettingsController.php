<?php

namespace App\Http\Controllers\Settings;

use App\Http\Resources\Settings\PublicSettingsResource;
use App\Models\Settings\PlatformSetting;

class PlatformPublicSettingsController
{
    public function __invoke(): PublicSettingsResource
    {
        return new PublicSettingsResource(PlatformSetting::get('maintenance_banner'));
    }
}
