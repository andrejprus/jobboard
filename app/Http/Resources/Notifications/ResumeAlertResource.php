<?php

namespace App\Http\Resources\Notifications;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

final class ResumeAlertResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return Arr::only($this->resource->attributesToArray(), [
            'id', 'user_id', 'name', 'keywords', 'search_criteria', 'created_at', 'updated_at',
        ]);
    }
}
