<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CandidateSettingsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'notify_application_updates' => $this->resource['notify_application_updates'],
            'notify_messages' => $this->resource['notify_messages'],
        ];
    }
}
