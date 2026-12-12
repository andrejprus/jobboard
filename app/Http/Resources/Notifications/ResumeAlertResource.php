<?php

namespace App\Http\Resources\Notifications;

use App\Http\Resources\Support\UnwrappedResource;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

final class ResumeAlertResource extends UnwrappedResource
{
    public function toArray(Request $request): array
    {
        return Arr::only($this->resource->attributesToArray(), [
            'id', 'user_id', 'name', 'keywords', 'search_criteria', 'created_at', 'updated_at',
        ]) + ['filter_labels' => $this->whenLoaded('filterLabels')];
    }
}
