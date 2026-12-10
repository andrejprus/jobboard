<?php

namespace App\Http\Resources\Identity;

use App\Http\Resources\Support\UnwrappedResource;
use Illuminate\Http\Request;

final class AuthenticationResource extends UnwrappedResource
{
    public function __construct(LegacyAccountResource $account, private readonly ?string $token)
    {
        parent::__construct($account);
    }

    public function toArray(Request $request): array
    {
        return [
            'user' => $this->resource,
            'token' => $this->whenNotNull($this->token),
        ];
    }
}
