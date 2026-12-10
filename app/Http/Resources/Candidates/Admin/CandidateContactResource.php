<?php

namespace App\Http\Resources\Candidates\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CandidateContactResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['email' => $this->resource['email'], 'phone' => $this->resource['phone']];
    }
}
