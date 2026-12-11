<?php

namespace App\Models\SystemHealth;

use Illuminate\Database\Eloquent\Model;

final class SqliteIntegrityCheck extends Model
{
    protected $table = 'pragma_integrity_check';

    public $timestamps = false;

    public static function passes(?string $connection = null): bool
    {
        return self::on($connection)->pluck('integrity_check')->all() === ['ok'];
    }
}
