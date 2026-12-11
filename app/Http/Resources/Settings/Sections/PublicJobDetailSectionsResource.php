<?php

namespace App\Http\Resources\Settings\Sections;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PublicJobDetailSectionsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['sections' => $this->resource->visibleKeys()];
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->headers->set('Cache-Control', 'no-store');
    }
}
