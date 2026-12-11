<?php

namespace App\Http\Requests\CompanyTeams;

use App\Enums\CompanyTeams\CompanyMembershipStatus;
use App\Rules\Fields;
use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\FluentRule;

final class UpdateTeamMemberRequest extends TeamMemberRequest
{
    public function rules(): array
    {
        return [
            'email' => Fields::email()->prohibited(),
            'location_id' => Fields::id()->nullable(),
            'membership_status' => FluentRule::field()
                ->sometimes()
                ->required()
                ->rule(Rule::enum(CompanyMembershipStatus::class)->except(CompanyMembershipStatus::Invited)),
            'is_public_contact' => FluentRule::boolean()
                ->sometimes()
                ->rule(Rule::in([false, '0', 0])),
            'role' => $this->role()->sometimes(),
            ...parent::rules(),
        ];
    }
}
