<?php

namespace App\Http\Resources\Verification;

use App\Http\Resources\Support\ApiDate;
use App\Models\Verification\CompanyVerificationDocument;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CompanyVerificationDocument */
final class CompanyVerificationDocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'mime_type' => $this->mime_type,
            'size_bytes' => $this->size_bytes,
            'created_at' => ApiDate::iso($this->created_at),
        ];
    }
}
