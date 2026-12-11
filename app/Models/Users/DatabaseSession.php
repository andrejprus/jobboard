<?php

namespace App\Models\Users;

use Illuminate\Database\Eloquent\Model;

final class DatabaseSession extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $keyType = 'string';

    public function getTable(): string
    {
        return config('session.table', 'sessions');
    }

    protected function casts(): array
    {
        return ['last_activity' => 'integer'];
    }
}
