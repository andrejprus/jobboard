<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class EmployerSettingsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'notify_new_applications' => $this->resource['notify_new_applications'],
            'notify_messages' => $this->resource['notify_messages'],
            'digest' => $this->resource['digest'],
            'default_job_visibility' => $this->resource['default_job_visibility'],
        ];
    }
}
