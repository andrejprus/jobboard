<?php

namespace App\Http\Requests\CompanyTeams;

use App\Rules\Fields;

final class UpdateTeamMemberRequest extends TeamMemberRequest
{
    public function rules(): array
    {
        return [
            'email' => Fields::email()->prohibited(),
            'role' => $this->role()->sometimes(),
            ...parent::rules(),
        ];
    }
}
