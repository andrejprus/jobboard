<?php

namespace App\Models\Companies;

use App\Models\CompanyTeams\CompanyMember;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Company extends Model
{
    use HasFactory;

    /**
     * Verification is set by administrators only (forceFill), never through mass assignment.
     */
    protected $guarded = ['id', 'verified_at', 'verified_by'];

    /**
     * Who verified the company is not part of any public or employer response.
     */
    protected $hidden = ['verified_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['verified_at' => 'datetime'];
    }

    /** @return HasOne<CompanyProfile, $this> */
    public function publicProfile(): HasOne
    {
        return $this->hasOne(CompanyProfile::class);
    }

    /** @return HasMany<JobListing, $this> */
    public function jobs(): HasMany
    {
        return $this->hasMany(JobListing::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(CompanyMember::class);
    }

    public function teamUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'company_members')->withPivot(['role', 'active', 'joined_at', 'department_id', 'position', 'permissions']);
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
