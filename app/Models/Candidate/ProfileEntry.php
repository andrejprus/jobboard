<?php

namespace App\Models\Candidate;

use Illuminate\Database\Eloquent\Model;

class ProfileEntry extends Model
{
    protected $table = 'candidate_profile_entries';

    protected $fillable = ['user_id', 'type', 'data'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }
}
