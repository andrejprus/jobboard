<?php

namespace App\Data\Jobs;

final readonly class JobCreationData
{
    /** @param array{title: string, description: string, location: string, category_id: int, job_type_id: int} $fields */
    public function __construct(public string $companyName, public array $fields, public ?array $skills, public array $occupation = []) {}
}
