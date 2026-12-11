<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_preference_weights', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('policy_id')->nullable()->constrained('job_preference_weights')->cascadeOnDelete();
            $table->string('signal')->unique();
            $table->smallInteger('weight')->default(0);
        });

        $weights = new class extends Model
        {
            protected $table = 'job_preference_weights';

            public $timestamps = false;
        };
        $policy = $weights->newQuery()->insertGetId(['signal' => 'candidate_recommendations']);
        $signals = [
            'category' => 3, 'employment_type' => 2, 'title' => 6, 'skills' => 3, 'industry' => 2,
            'country' => 2, 'country_conflict' => -3, 'region' => 2, 'city' => 3, 'legacy_location' => 2,
            'relocation' => 1, 'radius' => 4, 'radius_conflict' => -3, 'work_mode' => 2, 'work_mode_conflict' => -1,
            'remote_preference' => 2, 'remote_requirement' => 3, 'remote_conflict' => -4, 'office_preference' => 2,
            'contract' => 2, 'schedule' => 2, 'travel' => 1, 'no_travel' => 1, 'travel_conflict' => -2,
            'availability' => 2, 'availability_conflict' => -2, 'salary' => 3, 'salary_below' => -3, 'salary_above' => -3,
        ];
        $weights->newQuery()->insert(array_map(static fn (string $signal, int $weight): array => [
            'policy_id' => $policy, 'signal' => $signal, 'weight' => $weight,
        ], array_keys($signals), array_values($signals)));
    }

    public function down(): void
    {
        Schema::dropIfExists('job_preference_weights');
    }
};
