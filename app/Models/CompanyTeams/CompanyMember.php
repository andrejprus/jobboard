<?php

namespace App\Models\CompanyTeams;

use App\Enums\CompanyTeams\CompanyMembershipStatus;
use App\Enums\CompanyTeams\CompanyPermission;
use App\Enums\CompanyTeams\TeamMemberRole;
use App\Models\AtsPipeline\RecruitmentCase;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyOffice;
use App\Models\Jobs\JobFormDepartment;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use Database\Factories\CompanyTeams\CompanyMemberFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * @property CompanyMembershipStatus|null $membership_status
 * @property TeamMemberRole|null $role
 * @property Collection<int, CompanyPermission>|null $permissions
 * @property bool $active
 * @property bool $is_public_contact
 * @property int|null $location_id
 * @property string|null $work_email
 * @property string|null $work_phone
 * @property string|null $professional_description
 */
class CompanyMember extends Model
{
    /** @use HasFactory<CompanyMemberFactory> */
    use HasFactory;

    public const array SELF_PROFILE_FIELDS = ['work_email', 'work_phone', 'professional_description', 'is_public_contact'];

    protected $fillable = ['company_id', 'user_id', 'role', 'position', 'department_id', 'permissions', 'active', 'joined_at', 'location_id', 'membership_status'];

    protected $hidden = ['work_email', 'work_phone', 'professional_description'];

    protected function casts(): array
    {
        return [
            'role' => TeamMemberRole::class,
            'permissions' => AsEnumCollection::of(CompanyPermission::class),
            'active' => 'boolean',
            'membership_status' => CompanyMembershipStatus::class,
            'is_public_contact' => 'boolean',
            'joined_at' => 'datetime',
        ];
    }

    /** @param Builder<self> $query */
    public function scopeActiveRecruiters(Builder $query): void
    {
        $query->enabled()->whereIn('role', [TeamMemberRole::Recruiter, TeamMemberRole::HrManager])
            ->whereHas('user', fn (Builder $actor) => $actor->accountAvailable());
    }

    public function status(): CompanyMembershipStatus
    {
        return $this->membership_status ?? ($this->active ? CompanyMembershipStatus::Active : CompanyMembershipStatus::Inactive);
    }

    /** @param Builder<self> $query */
    public function scopeEnabled(Builder $query): void
    {
        $query->where('active', true)
            ->where(fn (Builder $state) => $state->whereNull('membership_status')->orWhere('membership_status', CompanyMembershipStatus::Active));
    }

    /** @param Builder<self> $query */
    public function scopePublicContacts(Builder $query): void
    {
        $query->enabled()->where('is_public_contact', true)->whereHas('user', fn (Builder $account) => $account->accountAvailable());
    }

    /** @return BelongsTo<CompanyOffice, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(CompanyOffice::class, 'location_id');
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function jobs(): BelongsToMany
    {
        return $this->belongsToMany(JobListing::class, 'company_member_jobs', 'company_member_id', 'job_id');
    }

    /** @return BelongsTo<JobFormDepartment, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(JobFormDepartment::class);
    }

    /** @return HasMany<RecruitmentCase, $this> */
    public function casesAssignedToUser(): HasMany
    {
        return $this->hasMany(RecruitmentCase::class, 'assigned_to', 'user_id');
    }

    /** @return HasMany<CompanyMemberJob, $this> */
    public function jobAssignments(): HasMany
    {
        return $this->hasMany(CompanyMemberJob::class);
    }
}
