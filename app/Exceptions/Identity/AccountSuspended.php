<?php

namespace App\Exceptions\Identity;

use Symfony\Component\HttpKernel\Exception\HttpException;

final class AccountSuspended extends HttpException
{
    public function __construct()
    {
        parent::__construct(403, 'This account is suspended.');
    }
}
