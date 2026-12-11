<?php

namespace App\Actions\Settings\Datasets;

use App\Models\Settings\PlatformSetting;

final class PreviewSystemDataset
{
    public function handle(): SettingsDatasetPlan
    {
        $defaults = PlatformSetting::defaults();
        $installed = PlatformSetting::query()->whereIn('key', array_keys($defaults))->pluck('key')->all();
        $missing = array_diff_key($defaults, array_flip($installed));
        ksort($missing, SORT_STRING);

        return new SettingsDatasetPlan(count($defaults), $missing);
    }
}
