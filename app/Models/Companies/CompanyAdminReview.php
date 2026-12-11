<?php

namespace App\Models\Companies;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CompanyAdminReview extends Model
{
    protected $primaryKey = 'company_id';

    public $incrementing = false;

    protected $fillable = ['status', 'publishing_restricted', 'note', 'updated_by'];

    protected function casts(): array
    {
        return ['publishing_restricted' => 'boolean'];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
