<?php

namespace App\Http\Resources\Identity;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TwoFactorResource extends JsonResource
{
    public function __construct(
        bool $enabled,
        #[\SensitiveParameter] private readonly ?string $secret = null,
        #[\SensitiveParameter] private readonly ?array $codes = null,
    ) {
        parent::__construct($enabled);
    }

    public function toArray(Request $request): array
    {
        return [
            'enabled' => $this->resource,
            'secret' => $this->whenNotNull($this->secret),
            'recovery_codes' => $this->whenNotNull($this->codes),
        ];
    }
}
