<?php

namespace App\Http\Requests\CompanyTeams;

use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

final class AcceptTeamInvitationRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return ['token' => Fields::text(64)->required()->rule('regex:/^[0-9a-f]{64}$/D')];
    }
}
