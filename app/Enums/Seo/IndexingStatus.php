<?php

namespace App\Enums\Seo;

enum IndexingStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Sent = 'sent';
    case Failed = 'failed';
    case Superseded = 'superseded';
}
