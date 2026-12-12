<?php

namespace App\Models\JobCategories;

use App\Enums\JobCategories\ProfessionSuggestionStatus;
use App\Models\Companies\Company;
use App\Models\Users\User;
use App\Policies\JobCategories\ProfessionSuggestionPolicy;
use Carbon\CarbonImmutable;
use Database\Factories\JobCategories\ProfessionSuggestionFactory;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property ProfessionSuggestionStatus $status
 * @property CarbonImmutable|null $reviewed_at
 * @property list<string> $alternative_names
 * @property list<string> $suggested_skills
 * @property list<int> $possible_duplicate_ids
 */
#[UsePolicy(ProfessionSuggestionPolicy::class)]
final class ProfessionSuggestion extends Model
{
    /** @use HasFactory<ProfessionSuggestionFactory> */
    use HasFactory;

    protected $fillable = [
        'company_id', 'author_id', 'profession_name', 'category_id', 'subcategory_id', 'description',
        'alternative_names', 'suggested_skills', 'locale', 'justification', 'submission_hash', 'possible_duplicate_ids',
    ];

    protected $attributes = ['status' => ProfessionSuggestionStatus::Pending->value];

    protected $hidden = ['author_id', 'reviewer_id', 'submission_hash', 'review_hash', 'possible_duplicate_ids'];

    protected function casts(): array
    {
        return [
            'alternative_names' => 'array', 'suggested_skills' => 'array', 'possible_duplicate_ids' => 'array',
            'status' => ProfessionSuggestionStatus::class, 'reviewed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class, 'subcategory_id');
    }

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function profession(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class, 'profession_id');
    }
}
