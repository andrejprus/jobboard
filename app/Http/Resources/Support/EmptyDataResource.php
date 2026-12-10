<?php

namespace App\Http\Resources\Support;

use Illuminate\Http\Request;

final class EmptyDataResource extends UnwrappedResource
{
    public function __construct()
    {
        parent::__construct(null);
    }

    public function toArray(Request $request): array
    {
        return ['data' => null];
    }
}
