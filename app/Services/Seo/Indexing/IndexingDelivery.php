<?php

namespace App\Services\Seo\Indexing;

use Carbon\CarbonInterface;

final readonly class IndexingDelivery
{
    public function __construct(
        public ?int $httpStatus,
        public ?string $error = null,
        public bool $retryable = false,
        public ?CarbonInterface $retryAt = null,
    ) {}
}
