<?php

namespace App\Http\Requests\CompanyTeams;

use App\Rules\Fields;

final class InviteTeamMemberRequest extends TeamMemberRequest
{
    public function rules(): array
    {
        return [
            'email' => Fields::email()->required(),
            'role' => $this->role(),
            ...parent::rules(),
        ];
    }
}
