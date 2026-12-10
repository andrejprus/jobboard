<?php

namespace App\Http\Resources\Notifications;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ReadNotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['read' => $this->resource];
    }
}
