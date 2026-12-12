<?php

namespace Database\Seeders;

use App\Models\Jobs\JobPreferenceWeight;
use Illuminate\Database\Seeder;

final class JobPreferenceWeightsSeeder extends Seeder
{
    public function run(): void
    {
        $policy = JobPreferenceWeight::query()->where('signal', JobPreferenceWeight::POLICY)->sole();
        $defaults = json_decode(file_get_contents(database_path('data/occupations/recommendation-signals.v1.json')), true, flags: JSON_THROW_ON_ERROR);
        $missing = array_diff_key($defaults, $policy->signals()->pluck('weight', 'signal')->all());
        if ($missing) {
            $policy->signals()->createMany(array_map(static fn (string $name, int $weight) => [
                'signal' => $name, 'weight' => $weight,
            ], array_keys($missing), array_values($missing)));
        }
    }
}
