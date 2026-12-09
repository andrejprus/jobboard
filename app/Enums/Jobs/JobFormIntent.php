<?php

namespace App\Enums\Jobs;

enum JobFormIntent: string
{
    case Publish = 'publish';
    case Save = 'save';
}
