<?php

namespace App\Models\CandidateProfiles;

use App\Models\Users\User;
use App\Support\SalaryAmounts;
use Database\Factories\CandidateProfiles\ProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property array<string, mixed>|null $data */
class Profile extends Model
{
    /** @use HasFactory<ProfileFactory> */
    use HasFactory;

    protected $table = 'candidate_profiles';

    protected $fillable = ['user_id', 'data'];

    protected $hidden = ['expected_salary_min_minor', 'expected_salary_max_minor'];

    protected function casts(): array
    {
        return ['data' => 'array', 'expected_salary_min_minor' => 'integer', 'expected_salary_max_minor' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected static function booted(): void
    {
        static::saving(static function (self $model): void {
            if ($model->isDirty('data')) {
                $model->forceFill(SalaryAmounts::profile($model->data ?? []));
            }
        });
    }
}
