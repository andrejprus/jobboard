<?php

namespace App\Models\Favorites;

use Illuminate\Database\Eloquent\Model;

final class CandidateFavorite extends Model
{
    public $incrementing = false;

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'job_id', 'created_at'];
}
