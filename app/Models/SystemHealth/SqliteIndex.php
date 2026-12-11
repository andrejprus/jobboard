<?php

namespace App\Models\SystemHealth;

use Illuminate\Database\Eloquent\Model;

final class SqliteIndex extends Model
{
    protected $table = 'pragma_index_list';

    public $timestamps = false;
}
