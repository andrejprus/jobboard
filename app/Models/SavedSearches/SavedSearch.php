<?php

namespace App\Models\SavedSearches;

use App\Enums\SavedSearches\SavedSearchKind;
use App\Models\Users\User;
use Database\Factories\SavedSearches\SavedSearchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array<string, mixed> $filters
 */
class SavedSearch extends Model
{
    /** @use HasFactory<SavedSearchFactory> */
    use HasFactory;

    protected $table = 'candidate_saved_searches';

    protected $fillable = ['user_id', 'title', 'filters', 'search_kind'];

    protected function casts(): array
    {
        return ['filters' => 'array', 'search_kind' => SavedSearchKind::class];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
