<?php

namespace App\Data\Messaging;

final readonly class OutgoingMessage
{
    /** @param list<array{path: string, name: string, extension: string, size_bytes: int}> $uploads */
    public function __construct(public string $body, public array $uploads = [], public ?string $nonce = null) {}
}
