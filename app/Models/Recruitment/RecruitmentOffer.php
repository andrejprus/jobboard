<?php

namespace App\Models\Recruitment;

use Illuminate\Database\Eloquent\Model;

final class RecruitmentOffer extends Model
{
    public const ACTIVE = ['draft', 'pending', 'approved', 'sent', 'accepted'];

    protected $fillable = ['title', 'terms', 'expires_on'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'responded_at' => 'datetime'];
    }

    public function expired(): bool
    {
        return $this->expires_on < now()->toDateString();
    }

    public function displayStatus(): string
    {
        return $this->status === 'sent' && $this->expired() ? 'expired' : $this->status;
    }
}
