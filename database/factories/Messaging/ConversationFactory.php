<?php

namespace Database\Factories\Messaging;

use App\Models\Messaging\Conversation;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Conversation>
 */
class ConversationFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'employer_id' => User::factory()->employer(),
            'seeker_id' => User::factory()->seeker(),
            'job_listing_id' => null,
        ];
    }
}
