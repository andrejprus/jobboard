<?php

namespace App\Http\Resources\Identity;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class BrowserSessionsResource extends JsonResource
{
    public function __construct(array $sessions, private readonly bool $available)
    {
        parent::__construct($sessions);
    }

    public function toArray(Request $request): array
    {
        return [
            'available' => $this->available,
            'sessions' => BrowserSessionResource::collection($this->resource),
        ];
    }
}
