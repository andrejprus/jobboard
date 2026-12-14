<?php

namespace App\Http\Resources\Companies\Admin;

use App\Http\Resources\Companies\Employer\CompanyManagementResource;
use App\Http\Resources\Companies\Employer\CompanyWorkspaceResource;
use App\Http\Resources\Verification\CompanyVerificationDocumentResource;
use App\Models\Companies\CompanyDocument;
use App\Models\CompanyTeams\CompanyMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CompanyAdminDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...(new CompanyAdminResource($this->resource['company']))->resolve($request),
            'has_verification_review' => $this->resource['has_verification_review'],
            'editor' => $this->when($this->resource['editor'] !== null, function () use ($request): array {
                $company = $this->resource['company'];
                $profile = $company->getRelation('publicProfile');
                $fields = (new CompanyWorkspaceResource($company, $profile))->resolve($request);
                $managed = (new CompanyManagementResource($company, $profile, $this->resource['editor']))->resolve($request);

                return [
                    'description' => $fields['description'],
                    'description_document' => $fields['description_document'],
                    'logo' => $fields['logo'],
                    'profile' => $fields['profile'],
                    ...$managed,
                ];
            }),
            'team' => collect($this->resource['team'])->map(static fn (CompanyMember $member): array => [
                'id' => $member->user_id,
                'name' => $member->getRelation('user')->name,
                'email' => null,
                'role' => $member->role->value,
                'position' => $member->position,
                'active' => (int) $member->active,
            ]),
            'verification_documents' => CompanyVerificationDocumentResource::collection($this->resource['verification_documents']),
            'company_documents' => $this->resource['company_documents']->map(fn (CompanyDocument $file) => [
                'id' => $file->id, 'title' => $file->title, 'filename' => $file->filename, 'type' => $file->type->value,
                'download_url' => route('audience.admin.company-documents.download', [
                    'company' => $this->resource['company']->id, 'document' => $file->id,
                ], false),
            ]),
            'history' => $this->resource['history'],
        ];
    }
}
