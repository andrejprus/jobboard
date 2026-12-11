<?php

namespace App\Models\SystemHealth;

use Illuminate\Database\Eloquent\Model;

final class SqliteSchemaEntry extends Model
{
    protected $table = 'sqlite_schema';

    public $timestamps = false;
}
