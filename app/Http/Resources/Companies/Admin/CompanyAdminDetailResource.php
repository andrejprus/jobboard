<?php

namespace App\Http\Resources\Companies\Admin;

use App\Http\Resources\Verification\CompanyVerificationDocumentResource;
use App\Models\CompanyTeams\CompanyMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CompanyAdminDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...(new CompanyAdminResource($this->resource['company']))->resolve($request),
            'team' => collect($this->resource['team'])->map(static fn (CompanyMember $member): array => [
                'id' => $member->user_id,
                'name' => $member->getRelation('user')->name,
                'email' => null,
                'role' => $member->role->value,
                'position' => $member->position,
                'active' => (int) $member->active,
            ]),
            'verification_documents' => CompanyVerificationDocumentResource::collection($this->resource['verification_documents']),
            'history' => $this->resource['history'],
        ];
    }
}
