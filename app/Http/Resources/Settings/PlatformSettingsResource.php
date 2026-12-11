<?php

namespace App\Http\Resources\Settings;

use App\Models\Settings\PlatformSetting;
use App\Support\Settings\PlatformUiSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PlatformSettingsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'revision' => PlatformSetting::revision($this->resource),
            'registration_enabled' => $this->resource['registration_enabled'],
            'maintenance_banner' => $this->resource['maintenance_banner'],
            'public_header_order' => $this->resource['public_header_order'],
            'public_header_icons' => $this->resource['public_header_icons'],
            'public_header_hidden' => $this->resource['public_header_hidden'],
            'date_formats' => $this->resource['date_formats'],
            'max_active_jobs_per_employer' => $this->resource['max_active_jobs_per_employer'],
            'candidate_headline_max' => $this->resource['candidate_headline_max'],
            'candidate_headline_label' => $this->resource['candidate_headline_label'],
            'candidate_headline_clearable' => $this->resource['candidate_headline_clearable'],
            'candidate_field_actions' => $this->resource['candidate_field_actions'],
            'job_field_actions' => $this->resource['job_field_actions'],
            'candidate_headline_bounds' => [
                'min' => PlatformSetting::CANDIDATE_HEADLINE_MIN,
                'max' => PlatformSetting::CANDIDATE_HEADLINE_MAX,
            ],
            ...PlatformUiSettings::values($this->resource),
        ];
    }
}
