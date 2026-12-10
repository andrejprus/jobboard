<?php

namespace App\Enums\ContentManagement;

enum ContactMessageStatus: string
{
    case Open = 'open';
    case Resolved = 'resolved';
}
