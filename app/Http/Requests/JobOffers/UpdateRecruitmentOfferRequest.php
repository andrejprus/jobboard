<?php

namespace App\Http\Requests\JobOffers;

use App\Rules\Fields;

final class UpdateRecruitmentOfferRequest extends SaveRecruitmentOfferRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'revision' => Fields::id()->required()];
    }
}
