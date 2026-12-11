<?php

namespace App\Http\Controllers\Settings\Admin;

use App\Actions\Settings\Datasets\PreviewSystemDataset;
use App\Actions\Settings\Datasets\SettingsDatasetPlan;
use App\Actions\Settings\Datasets\SyncSystemDataset;
use App\Http\Requests\Settings\SyncSystemDatasetRequest;
use App\Http\Resources\Settings\SystemDatasetSyncResource;

final class SystemDatasetSyncController
{
    public function preview(string $dataset, PreviewSystemDataset $preview): SystemDatasetSyncResource
    {
        abort_unless($dataset === SettingsDatasetPlan::CODE, 404);

        return new SystemDatasetSyncResource($preview->handle());
    }

    public function sync(SyncSystemDatasetRequest $request, SyncSystemDataset $sync): SystemDatasetSyncResource
    {
        $result = $sync->handle($request->validated('revision'));

        return new SystemDatasetSyncResource($result['plan'], $result['inserted']);
    }
}
