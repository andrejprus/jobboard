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

    protected $hidden = [
        'expected_salary_min_minor', 'expected_salary_max_minor', 'directory_experience_years',
        'directory_work_modes', 'directory_employment_types',
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array', 'expected_salary_min_minor' => 'integer', 'expected_salary_max_minor' => 'integer',
            'directory_experience_years' => 'double', 'directory_work_modes' => 'array', 'directory_employment_types' => 'array',
        ];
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
                $data = $model->data ?? [];
                $preferences = (array) ($data['job_preferences'] ?? []);
                $legacy = (array) ($data['preferences'] ?? []);
                $experience = $data['experience_years'] ?? null;
                $modes = array_key_exists('preferred_work_modes', $preferences)
                    ? $preferences['preferred_work_modes'] : ($legacy['work_formats'] ?? []);
                $employment = array_key_exists('preferred_employment_types', $preferences)
                    ? $preferences['preferred_employment_types'] : ($legacy['job_type_ids'] ?? []);

                $model->forceFill([
                    ...SalaryAmounts::profile($data),
                    'directory_experience_years' => is_numeric($experience) ? (float) $experience : null,
                    'directory_work_modes' => array_values(array_unique(array_map(mb_strtolower(...), array_filter((array) $modes, is_string(...))))),
                    'directory_employment_types' => array_values(array_unique(array_map(intval(...), array_filter((array) $employment, is_numeric(...))))),
                ]);
            }
        });
    }
}
