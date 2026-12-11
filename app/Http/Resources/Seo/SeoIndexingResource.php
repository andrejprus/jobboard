<?php

namespace App\Http\Resources\Seo;

use App\Http\Resources\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class SeoIndexingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $operation = $this->resource;

        return [
            ...$operation->only(['id', 'job_id', 'url', 'attempts', 'last_http_status', 'error_code']),
            'type' => $operation->type->value,
            'status' => $operation->status->value,
            'available_at' => ApiDate::iso($operation->available_at),
            'sent_at' => ApiDate::iso($operation->sent_at),
        ];
    }
}
