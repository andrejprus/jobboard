<?php

namespace App\Models\JobCategories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property CarbonImmutable $imported_at
 * @property array<string, mixed> $statistics
 */
final class OccupationImport extends Model
{
    public $timestamps = false;

    protected $fillable = ['source', 'version', 'locale', 'checksum', 'statistics', 'imported_at'];

    protected function casts(): array
    {
        return ['statistics' => 'array', 'imported_at' => 'immutable_datetime'];
    }
}
