<?php

namespace App\Models\Candidate;

use Illuminate\Database\Eloquent\Model;

class ProfileEntry extends Model
{
    protected $table = 'candidate_profile_entries';

    protected $fillable = ['user_id', 'type', 'data', 'sort_order', 'unique_key'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }
}
