<?php

namespace App\Models\JobOffers;

use Illuminate\Database\Eloquent\Model;

final class RecruitmentOffer extends Model
{
    public const ACTIVE = ['draft', 'pending', 'approved', 'sent', 'accepted'];

    public const TERMS_LIMIT = 20000;

    protected $fillable = ['title', 'terms', 'terms_document', 'expires_on'];

    protected function casts(): array
    {
        return ['terms_document' => 'array', 'sent_at' => 'datetime', 'responded_at' => 'datetime'];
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
