<?php

namespace App\Models;

use App\Support\BooleanSearch;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JobListing extends Model
{
    /** @use HasFactory<\Database\Factories\JobListingFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function jobType(): BelongsTo
    {
        return $this->belongsTo(JobType::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class, 'job_id');
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('status', 'active');
    }

    public function scopeFilter(Builder $query, array $filters): void
    {
        if ($filters['category_id'] ?? false) {
            $query->where('category_id', $filters['category_id']);
        }

        if ($filters['type'] ?? false) {
            $query->where('job_type_id', $filters['type']);
        }

        if ($filters['search'] ?? false) {
            $search = (string) $filters['search'];
            $query->where(
                fn (Builder $q) => BooleanSearch::whereContains($q, 'job_listings.title', $search)
                    ->tap(fn (Builder $q) => BooleanSearch::whereContains($q, 'job_listings.description', $search, 'or'))
                    ->orWhereHas('company', fn (Builder $c) => BooleanSearch::whereContains($c, 'companies.name', $search))
            );
        }
    }

    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'job_skill', 'job_listing_id');
    }

    /**
     * Whether the user is the employer whose company posted this job.
     */
    public function isOwnedBy(?User $user): bool
    {
        $companyId = $user?->company?->getKey();

        return $companyId !== null && (int) $this->company_id === (int) $companyId;
    }
}
