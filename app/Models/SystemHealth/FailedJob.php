<?php

namespace App\Models\SystemHealth;

use Illuminate\Database\Eloquent\Model;

final class FailedJob extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['payload', 'exception'];
}
