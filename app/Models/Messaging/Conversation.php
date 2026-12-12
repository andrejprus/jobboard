<?php

namespace App\Models\Messaging;

use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int|null $company_id
 */
class Conversation extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected $hidden = ['company_bound'];

    protected function casts(): array
    {
        return ['company_bound' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function employer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employer_id');
    }

    /** @return BelongsTo<User, $this> */
    public function seeker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seeker_id');
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<JobListing, $this> */
    public function jobListing(): BelongsTo
    {
        return $this->belongsTo(JobListing::class, 'job_listing_id');
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    /**
     * Whether the user is the employer or the seeker in this conversation.
     */
    public function hasParticipant(User $user): bool
    {
        return in_array((int) $user->getKey(), [(int) $this->employer_id, (int) $this->seeker_id], true);
    }
}
