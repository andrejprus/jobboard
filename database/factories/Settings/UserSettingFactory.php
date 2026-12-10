<?php

namespace Database\Factories\Settings;

use App\Models\Settings\UserSetting;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserSetting>
 */
class UserSettingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->seeker(),
            'data' => [],
        ];
    }
}
