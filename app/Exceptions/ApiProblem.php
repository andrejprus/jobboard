<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

final class ApiProblem extends HttpException
{
    private function __construct(int $status, public readonly string $errorCode, string $message)
    {
        parent::__construct($status, $message);
    }

    public static function translated(int $status, string $translationKey, array $replace = [], ?string $code = null): self
    {
        return new self($status, $code ?? $translationKey, __($translationKey, $replace));
    }

    public static function when(mixed $condition, int $status, string $translationKey, array $replace = []): void
    {
        if ($condition) {
            throw self::translated($status, $translationKey, $replace);
        }
    }

    public static function unless(mixed $condition, int $status, string $translationKey, array $replace = []): void
    {
        if (! $condition) {
            throw self::translated($status, $translationKey, $replace);
        }
    }
}
