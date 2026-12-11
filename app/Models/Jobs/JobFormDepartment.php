<?php

namespace App\Models\Jobs;

use App\Models\Companies\Company;
use App\Models\Companies\CompanyOffice;
use App\Models\CompanyTeams\CompanyMember;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class JobFormDepartment extends Model
{
    public const array FIELDS = [
        'name', 'description', 'parent_id', 'manager_id', 'location_id', 'employees_count',
        'icon', 'is_active', 'is_public', 'sort_order',
    ];

    protected $fillable = [...self::FIELDS, 'company_id'];

    protected function casts(): array
    {
        return ['employees_count' => 'integer', 'is_active' => 'boolean', 'is_public' => 'boolean', 'sort_order' => 'integer'];
    }

    /** @return BelongsTo<self, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return BelongsTo<CompanyOffice, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(CompanyOffice::class);
    }

    /** @return BelongsTo<CompanyMember, $this> */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(CompanyMember::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
