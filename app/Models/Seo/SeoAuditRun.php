<?php

namespace App\Models\Seo;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property CarbonImmutable $started_at
 */
final class SeoAuditRun extends Model
{
    public $timestamps = false;

    protected $fillable = ['started_at', 'finished_at', 'metrics', 'issue_counts'];

    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'metrics' => 'array',
            'issue_counts' => 'array',
        ];
    }
}
