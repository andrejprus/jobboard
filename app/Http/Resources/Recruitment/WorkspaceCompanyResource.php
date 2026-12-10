<?php

namespace App\Http\Resources\Recruitment;

use App\Http\Resources\Companies\Employer\CompanyWorkspaceResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

final class WorkspaceCompanyResource extends JsonResource
{
    public function __construct(array $data, private readonly bool $editable)
    {
        parent::__construct($data);
    }

    public function toArray(Request $request): array
    {
        ['company' => $company, 'profile' => $companyProfile, 'review' => $review] = $this->resource;
        $profile = (new CompanyWorkspaceResource($company, $companyProfile))->resolve($request);
        if (! $this->editable) {
            $profile['profile'] = Arr::except($profile['profile'], ['legal_address', 'office_address', 'legal_name', 'registration_number', 'vat_number', 'email', 'phone']);
        }

        return [
            ...$profile,
            'verification' => [
                'status' => $review->status ?? ($company->verified_at === null ? 'unverified' : 'verified'),
                'publishing_restricted' => (bool) ($review->publishing_restricted ?? false),
                'note' => $this->editable ? ($review->note ?? null) : null,
            ],
            'can_manage' => $this->editable,
        ];
    }
}
