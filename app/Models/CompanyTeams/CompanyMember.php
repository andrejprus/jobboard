<?php

namespace App\Models\CompanyTeams;

use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use Database\Factories\CompanyTeams\CompanyMemberFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class CompanyMember extends Model
{
    /** @use HasFactory<CompanyMemberFactory> */
    use HasFactory;

    protected $fillable = ['company_id', 'user_id', 'role', 'position', 'department_id', 'permissions', 'active', 'joined_at'];

    protected function casts(): array
    {
        return ['permissions' => 'array', 'active' => 'boolean', 'joined_at' => 'datetime'];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function jobs(): BelongsToMany
    {
        return $this->belongsToMany(JobListing::class, 'company_member_jobs', 'company_member_id', 'job_id');
    }
}
