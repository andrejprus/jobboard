<?php

namespace App\Models\CandidateProfiles;

use App\Models\Users\User;
use Database\Factories\CandidateProfiles\ProfileEntryFactory;
use Illuminate\Database\Eloquent\Builder;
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

    protected $hidden = ['timeline_position_set'];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<self, $this> */
    public function ownEntry(): BelongsTo
    {
        return $this->belongsTo(self::class, $this->getKeyName());
    }

    /** @param Builder<self> $entries */
    public function scopeInTimelineOrder(Builder $entries): void
    {
        $entries->withExists(['ownEntry as timeline_position_set' => static fn (Builder $entry) => $entry->whereNotNull('sort_order')])
            ->orderByDesc('timeline_position_set')->orderBy('sort_order')
            ->orderByDesc('data->current')->orderByDesc('data->starts_at')->orderByDesc('id');
    }
}
