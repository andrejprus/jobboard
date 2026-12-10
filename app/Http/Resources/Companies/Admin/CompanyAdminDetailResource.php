<?php

namespace App\Http\Resources\Companies\Admin;

use App\Http\Resources\Verification\CompanyVerificationDocumentResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CompanyAdminDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...(new CompanyAdminResource($this->resource['company']))->resolve($request),
            'team' => collect($this->resource['team'])->map(static fn (object $member): array => [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
                'role' => $member->role,
                'position' => $member->position,
                'active' => $member->active,
            ]),
            'verification_documents' => CompanyVerificationDocumentResource::collection($this->resource['verification_documents']),
            'history' => $this->resource['history'],
        ];
    }
}
