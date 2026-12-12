<?php

namespace App\Models\Jobs;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class JobPreferenceWeight extends Model
{
    public const POLICY = 'candidate_recommendations';

    public $timestamps = false;

    protected $fillable = ['signal', 'weight'];

    /** @return HasMany<self, $this> */
    public function signals(): HasMany
    {
        return $this->hasMany(self::class, 'policy_id');
    }
}
