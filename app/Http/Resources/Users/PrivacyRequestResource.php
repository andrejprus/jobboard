<?php

namespace App\Http\Resources\Users;

use App\Http\Resources\Support\ApiDate;
use App\Models\Users\CandidatePrivacyRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CandidatePrivacyRequest */
final class PrivacyRequestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'status' => $this->status,
            'resolution_note' => $this->resolution_note,
            'created_at' => $this->when(property_exists($this->resource, 'created_at'), fn () => ApiDate::iso($this->created_at)),
            'updated_at' => $this->when(property_exists($this->resource, 'updated_at'), fn () => ApiDate::iso($this->updated_at)),
        ];
    }
}
