<?php

namespace App\Http\Resources\Support;

use Illuminate\Http\Request;

final class MessageResource extends UnwrappedResource
{
    public function __construct(private readonly string $message)
    {
        parent::__construct($message);
    }

    public function toArray(Request $request): array
    {
        return ['message' => $this->message];
    }
}
