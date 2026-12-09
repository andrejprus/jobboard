<?php

namespace App\Enums\JobOffers;

enum OfferAction: string
{
    case Submit = 'submit';
    case Approve = 'approve';
    case ReturnToDraft = 'return';
    case Send = 'send';
    case Withdraw = 'withdraw';

    /** @return array{string, string} */
    public function transition(): array
    {
        return match ($this) {
            self::Submit => ['draft', 'pending'],
            self::Approve => ['pending', 'approved'],
            self::ReturnToDraft => ['pending', 'draft'],
            self::Send => ['approved', 'sent'],
            self::Withdraw => throw new \LogicException('Withdraw has multiple source states.'),
        };
    }
}
