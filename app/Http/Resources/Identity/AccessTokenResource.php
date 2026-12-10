<?php

namespace App\Http\Resources\Identity;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class AccessTokenResource extends JsonResource
{
    public function __construct(array $token, private readonly bool $includeAbilities = false)
    {
        parent::__construct($token);
    }

    public function toArray(Request $request): array
    {
        return [
            'token' => $this->resource['token'],
            'token_type' => $this->resource['token_type'],
            'expires_at' => $this->resource['expires_at'],
            'abilities' => $this->when($this->includeAbilities, $this->resource['abilities']),
        ];
    }
}
