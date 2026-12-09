<?php

namespace App\Models\Candidate;

use Illuminate\Database\Eloquent\Model;

class Profile extends Model
{
    protected $table = 'candidate_profiles';

    protected $fillable = ['user_id', 'data'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }
}
