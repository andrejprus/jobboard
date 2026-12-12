<?php

namespace App\Models\JobOffers;

use App\Models\Media\Concerns\HasRecruitmentDocuments;
use App\Enums\JobOffers\OfferStatus;
use App\Models\Applications\Application;
use App\Models\Companies\Company;
use Database\Factories\JobOffers\RecruitmentOfferFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property OfferStatus $status
 * @property-read OfferStatus $display_status
 * @property \Illuminate\Support\Carbon|null $sent_at
 * @property \Illuminate\Support\Carbon|null $responded_at
 * @property-read bool $avatar_visible
 */
final class RecruitmentOffer extends Model
{
    use HasRecruitmentDocuments;
    /** @use HasFactory<RecruitmentOfferFactory> */
    use HasFactory;

    public const TERMS_LIMIT = 20000;

    protected $fillable = ['title', 'terms', 'terms_document', 'expires_on'];

    protected function casts(): array
    {
        return [
            'status' => OfferStatus::class, 'display_status' => OfferStatus::class,
            'terms_document' => 'array', 'sent_at' => 'datetime', 'responded_at' => 'datetime',
        ];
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

    public function displayStatus(): OfferStatus
    {
        return $this->status === OfferStatus::Sent && $this->expired() ? OfferStatus::Expired : $this->status;
    }
}
