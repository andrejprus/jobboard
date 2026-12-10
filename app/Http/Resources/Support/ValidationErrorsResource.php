<?php

namespace App\Http\Resources\Support;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class ValidationErrorsResource extends UnwrappedResource
{
    public function __construct(private readonly ValidationException $failure)
    {
        parent::__construct($failure);
    }

    public function toArray(Request $request): array
    {
        return [
            'message' => $this->failure->getMessage(),
            'errors' => $this->failure->errors(),
        ];
    }
}
