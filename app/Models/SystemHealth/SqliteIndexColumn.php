<?php

namespace App\Models\SystemHealth;

use Illuminate\Database\Eloquent\Model;

final class SqliteIndexColumn extends Model
{
    protected $table = 'pragma_index_xinfo';

    public $timestamps = false;
}
