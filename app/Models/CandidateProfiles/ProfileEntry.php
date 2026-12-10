<?php

namespace App\Models\CandidateProfiles;

use App\Models\Users\User;
use Database\Factories\CandidateProfiles\ProfileEntryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property array<string, mixed>|null $data */
class ProfileEntry extends Model
{
    /** @use HasFactory<ProfileEntryFactory> */
    use HasFactory;

    protected $table = 'candidate_profile_entries';

    protected $fillable = ['user_id', 'type', 'data', 'sort_order', 'unique_key'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
