<?php

namespace App\Data\Jobs;

final readonly class CreatedJobDraft
{
    public function __construct(public object $record, public bool $created) {}
}
