<?php

namespace App\Enums\Jobs;

enum JobAdminSort: string
{
    case Id = 'id';
    case Title = 'title';
    case CreatedAt = 'created_at';
    case Status = 'status';
}
