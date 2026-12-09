<?php

namespace App\Models\Skills;

use App\Models\Jobs\JobListing;
use App\Models\Users\User;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Skill extends Model
{
    use HasFactory;

    protected $fillable = ['name'];

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'skill_user');
    }

    public function jobs(): BelongsToMany
    {
        return $this->belongsToMany(JobListing::class, 'job_skill', 'skill_id', 'job_listing_id');
    }
}
