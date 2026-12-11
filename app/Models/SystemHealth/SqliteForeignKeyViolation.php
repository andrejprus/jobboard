<?php

namespace App\Models\SystemHealth;

use Illuminate\Database\Eloquent\Model;

final class SqliteForeignKeyViolation extends Model
{
    protected $table = 'pragma_foreign_key_check';

    public $timestamps = false;
}
