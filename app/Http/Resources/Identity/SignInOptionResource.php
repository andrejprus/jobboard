<?php

namespace App\Http\Resources\Identity;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class SignInOptionResource extends JsonResource
{
    /** @return array{cabinet:string,email:string,password:string} */
    public function toArray(Request $request): array
    {
        return [
            'cabinet' => $this->resource['cabinet'],
            'email' => $this->resource['email'],
            'password' => $this->resource['password'],
        ];
    }
}
