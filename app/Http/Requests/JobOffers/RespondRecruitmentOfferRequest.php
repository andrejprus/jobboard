<?php

namespace App\Http\Requests\JobOffers;

use App\Enums\JobOffers\OfferResponse;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class RespondRecruitmentOfferRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return ['response' => FluentRule::string()->required()->enum(OfferResponse::class)];
    }
}
