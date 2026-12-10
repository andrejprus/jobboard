<?php

namespace App\Http\Resources\Identity;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class BrowserSessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['id'],
            'current' => $this->resource['current'],
            'user_agent' => $this->resource['user_agent'],
            'ip_address' => $this->resource['ip_address'],
            'last_activity_at' => $this->resource['last_activity_at'],
        ];
    }
}
