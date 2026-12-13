<?php

namespace App\Services\Jobs;

use LogicException;

final class RefreshKey
{
    public const ORIGIN = 'https://jobboard.prus.dev';

    public static function token(): string
    {
        $key = (string) config('app.key');
        if ($key === '') {
            throw new LogicException('Missing application key.');
        }

        return hash_hmac('sha256', self::ORIGIN.'/jobs/sources/refresh/v1', $key);
    }
}
