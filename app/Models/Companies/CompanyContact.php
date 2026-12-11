<?php

namespace App\Models\Companies;

use App\Enums\Companies\CompanyContactKind;
use App\Enums\Companies\CompanyContactMethod;
use Database\Factories\Companies\CompanyContactFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CompanyContactKind $kind
 * @property CompanyContactMethod|null $preferred_contact_method
 * @property string $value
 * @property string|null $contact_person
 * @property string|null $contact_position
 * @property string|null $contact_hours
 */
final class CompanyContact extends Model
{
    /** @use HasFactory<CompanyContactFactory> */
    use HasFactory;

    public const array FIELDS = [
        'kind', 'value', 'contact_person', 'contact_position', 'preferred_contact_method', 'contact_hours',
        'is_public',
    ];

    protected $fillable = [...self::FIELDS, 'company_id'];

    protected function casts(): array
    {
        return [
            'kind' => CompanyContactKind::class,
            'preferred_contact_method' => CompanyContactMethod::class,
            'is_public' => 'boolean',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
