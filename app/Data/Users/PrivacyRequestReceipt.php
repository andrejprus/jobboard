<?php

namespace App\Data\Users;

use App\Enums\Users\PrivacyRequestKind;
use App\Enums\Users\PrivacyRequestStatus;

final readonly class PrivacyRequestReceipt
{
    public function __construct(
        public int $id,
        public PrivacyRequestKind $kind,
        public PrivacyRequestStatus $status,
    ) {}
}
