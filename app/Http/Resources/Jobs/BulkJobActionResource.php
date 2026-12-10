<?php

namespace App\Http\Resources\Jobs;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class BulkJobActionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['updated_count' => $this->resource];
    }
}
