<?php

namespace App\Data\Jobs;

use App\Enums\Jobs\JobStatus;

final readonly class JobUpdateData
{
    public function __construct(public array $fields, public ?JobStatus $status, public ?array $skills, public array $occupation = []) {}
}
