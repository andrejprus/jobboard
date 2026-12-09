<?php

namespace App\Models\Applications;

use App\Models\Jobs\JobListing;
use App\Models\Users\User;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Application extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $hidden = ['resume_path'];

    protected function casts(): array
    {
        return ['withdrawn_at' => 'datetime', 'screening_answers' => 'array'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobListing::class, 'job_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
