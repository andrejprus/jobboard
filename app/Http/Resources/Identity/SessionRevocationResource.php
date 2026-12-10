<?php

namespace App\Http\Resources\Identity;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class SessionRevocationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['revoked' => $this->resource];
    }
}
