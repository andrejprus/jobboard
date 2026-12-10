<?php

namespace App\Http\Resources\Support;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class IdentifierResource extends JsonResource
{
    public function __construct(int|string $id)
    {
        parent::__construct($id);
    }

    public function toArray(Request $request): array
    {
        return ['id' => $this->resource];
    }
}
