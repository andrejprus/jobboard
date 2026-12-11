<?php

namespace App\Models\AtsPipeline;

use App\Enums\Applications\ApplicationStatus;
use App\Models\Companies\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property ApplicationStatus|null $public_status */
final class RecruitmentStageDefinition extends Model
{
    public $timestamps = false;

    protected $table = 'recruitment_stages';

    protected $fillable = ['company_id', 'key', 'name', 'public_status', 'position'];

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    protected function casts(): array
    {
        return ['public_status' => ApplicationStatus::class];
    }
}
