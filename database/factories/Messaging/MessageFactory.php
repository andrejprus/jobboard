<?php

namespace Database\Factories\Messaging;

use App\Models\Messaging\Conversation;
use App\Models\Messaging\Message;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'sender_id' => fn (array $attributes) => Conversation::find($attributes['conversation_id'])->employer_id,
            'content' => $this->faker->sentence(),
        ];
    }
}
