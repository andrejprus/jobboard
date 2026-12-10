<?php

namespace App\Enums\JobOffers;

enum OfferAction: string
{
    case Submit = 'submit';
    case Approve = 'approve';
    case ReturnToDraft = 'return';
    case Send = 'send';
    case Withdraw = 'withdraw';

    /** @return array{OfferStatus, OfferStatus} */
    public function transition(): array
    {
        return match ($this) {
            self::Submit => [OfferStatus::Draft, OfferStatus::Pending],
            self::Approve => [OfferStatus::Pending, OfferStatus::Approved],
            self::ReturnToDraft => [OfferStatus::Pending, OfferStatus::Draft],
            self::Send => [OfferStatus::Approved, OfferStatus::Sent],
            self::Withdraw => throw new \LogicException('Withdraw has multiple source states.'),
        };
    }
}
