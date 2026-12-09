<?php

namespace App\Models\CandidateProfiles;

use Illuminate\Database\Eloquent\Model;

/** @property array<string, mixed>|null $data */
class Profile extends Model
{
    protected $table = 'candidate_profiles';

    protected $fillable = ['user_id', 'data'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }
}
