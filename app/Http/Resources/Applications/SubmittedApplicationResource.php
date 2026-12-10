<?php

namespace App\Http\Resources\Applications;

use App\Http\Resources\Support\UnwrappedResource;
use Illuminate\Http\Request;

final class SubmittedApplicationResource extends UnwrappedResource
{
    public function toArray(Request $request): array
    {
        return [
            'message' => __('jobboard_messages.application_submitted'),
            'application' => new ApplicationSummaryResource($this->resource),
        ];
    }
}
