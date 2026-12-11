<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('candidate_profiles', function (Blueprint $table): void {
            $table->double('directory_experience_years')->nullable()->index();
            $table->json('directory_work_modes')->nullable();
            $table->json('directory_employment_types')->nullable();
        });

        $profiles = new class extends Model
        {
            protected $table = 'candidate_profiles';

            public $timestamps = false;

            protected function casts(): array
            {
                return ['data' => 'array', 'directory_work_modes' => 'array', 'directory_employment_types' => 'array'];
            }
        };
        foreach ($profiles->newQuery()->select(['id', 'data'])->lazyById(500) as $profile) {
            $data = $profile->getAttribute('data') ?? [];
            $preferences = (array) ($data['job_preferences'] ?? []);
            $legacy = (array) ($data['preferences'] ?? []);
            $experience = $data['experience_years'] ?? null;
            $modes = array_key_exists('preferred_work_modes', $preferences)
                ? $preferences['preferred_work_modes'] : ($legacy['work_formats'] ?? []);
            $employment = array_key_exists('preferred_employment_types', $preferences)
                ? $preferences['preferred_employment_types'] : ($legacy['job_type_ids'] ?? []);

            $profile->forceFill([
                'directory_experience_years' => is_numeric($experience) ? (float) $experience : null,
                'directory_work_modes' => array_values(array_unique(array_map(mb_strtolower(...), array_filter((array) $modes, is_string(...))))),
                'directory_employment_types' => array_values(array_unique(array_map(intval(...), array_filter((array) $employment, is_numeric(...))))),
            ])->save();
        }
    }

    public function down(): void
    {
        Schema::table('candidate_profiles', function (Blueprint $table): void {
            $table->dropIndex(['directory_experience_years']);
            $table->dropColumn(['directory_experience_years', 'directory_work_modes', 'directory_employment_types']);
        });
    }
};
