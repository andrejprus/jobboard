<?php

namespace App\Http\Resources\Notifications;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class NotificationPreferencesResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'in_app' => $this->resource['in_app'],
            'email' => (object) $this->resource['email'],
            'search_digest' => $this->resource['search_digest'],
        ];
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->header('Cache-Control', 'private, no-store');
    }
}
