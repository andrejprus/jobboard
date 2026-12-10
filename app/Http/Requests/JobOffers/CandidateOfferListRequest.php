<?php

namespace App\Http\Requests\JobOffers;

use App\Http\Requests\Support\PageRequest;
use App\Rules\Fields;

final class CandidateOfferListRequest extends PageRequest
{
    public function rules(): array
    {
        return [...parent::rules(), 'offer_id' => Fields::id()->sometimes()];
    }

    public function offerId(): ?int
    {
        return $this->safe()->has('offer_id') ? $this->safe()->integer('offer_id') : null;
    }
}
