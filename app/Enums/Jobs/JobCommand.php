<?php

namespace App\Enums\Jobs;

enum JobCommand: string
{
    case Publish = 'publish';
    case Pause = 'pause';
    case Extend = 'extend';
    case Close = 'close';
    case Archive = 'archive';
    case Copy = 'copy';
}
