<?php

namespace Database\Factories\Settings;

use App\Models\Settings\PlatformSetting;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Cache;

/**
 * @extends Factory<PlatformSetting>
 */
class PlatformSettingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => 'registration_enabled',
            'value' => true,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (): void {
            Cache::forget(PlatformSetting::CACHE_KEY);
        });
    }
}
