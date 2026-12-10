<?php

namespace App\Models\JobOffers;

use App\Models\Applications\Application;
use App\Models\Companies\Company;
use Database\Factories\JobOffers\RecruitmentOfferFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class RecruitmentOffer extends Model
{
    /** @use HasFactory<RecruitmentOfferFactory> */
    use HasFactory;

    public const ACTIVE = ['draft', 'pending', 'approved', 'sent', 'accepted'];

    public const TERMS_LIMIT = 20000;

    protected $fillable = ['title', 'terms', 'terms_document', 'expires_on'];

    protected function casts(): array
    {
        return ['terms_document' => 'array', 'sent_at' => 'datetime', 'responded_at' => 'datetime'];
    }

    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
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
