<?php

namespace App\Http\Resources\Settings;

use App\Actions\Settings\Datasets\SettingsDatasetPlan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class SystemDatasetSyncResource extends JsonResource
{
    /** @param list<string> $inserted */
    public function __construct(SettingsDatasetPlan $plan, private readonly array $inserted = [])
    {
        parent::__construct($plan);
    }

    public function toArray(Request $request): array
    {
        /** @var SettingsDatasetPlan $plan */
        $plan = $this->resource;
        $missing = $plan->missing();

        return [
            'code' => SettingsDatasetPlan::CODE,
            'revision' => $plan->revision,
            'expected' => $plan->expected,
            'present' => $plan->expected - count($missing),
            'missing' => $missing,
            'inserted' => $this->inserted,
        ];
    }
}
