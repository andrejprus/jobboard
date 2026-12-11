<?php

namespace App\Models\Companies;

use App\Enums\Companies\CompanyVerificationStatus;
use App\Models\JobCategories\ReferenceEntry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property CompanyVerificationStatus $verification_status */
final class CompanyCertification extends Model
{
    public const array FIELDS = [
        'certification_type_id', 'title', 'issuer', 'credential_number', 'issued_at', 'expires_at',
        'does_not_expire', 'credential_url', 'document_id', 'description', 'is_public',
    ];

    protected $fillable = [...self::FIELDS, 'company_id'];

    protected function casts(): array
    {
        return [
            'does_not_expire' => 'boolean',
            'is_public' => 'boolean',
            'issued_at' => 'immutable_date:Y-m-d',
            'expires_at' => 'immutable_date:Y-m-d',
            'verification_status' => CompanyVerificationStatus::class,
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class, 'certification_type_id');
    }

    /** @return BelongsTo<CompanyDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(CompanyDocument::class);
    }
}
