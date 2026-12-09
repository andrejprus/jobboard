<?php

namespace App\Models\Interviews;

use App\Models\Applications\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecruitmentInterview extends Model
{
    protected $fillable = [
        'application_id', 'company_id', 'organizer_id', 'starts_at', 'ends_at', 'proposed_at',
        'timezone', 'format', 'location', 'contact', 'instructions', 'status',
    ];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'proposed_at' => 'datetime'];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }
}
