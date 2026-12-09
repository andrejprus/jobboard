<?php

namespace App\Http\Requests\Candidate;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class RespondRecruitmentOfferRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return ['response' => FluentRule::string()->required()->in(['accept', 'decline'])];
    }
}
