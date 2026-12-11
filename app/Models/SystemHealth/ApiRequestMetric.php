<?php

namespace App\Models\SystemHealth;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class ApiRequestMetric extends Model
{
    public $timestamps = false;

    protected $fillable = ['hour', 'route', 'status', 'requests', 'duration_ms', 'sql_ms', 'slow_queries'];

    /** @return HasMany<self, $this> */
    public function routeBuckets(): HasMany
    {
        return $this->hasMany(self::class, 'route', 'route');
    }
}
