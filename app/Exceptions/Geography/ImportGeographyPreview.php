<?php

namespace App\Exceptions\Geography;

use RuntimeException;

final class ImportGeographyPreview extends RuntimeException
{
    public function __construct(public readonly array $report)
    {
        parent::__construct('Roll back the geography preview.');
    }
}
