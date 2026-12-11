<?php

namespace Tests\Feature\IndividualActions;

use App\Models\Applications\Application;
use App\Models\Jobs\JobListing;
use App\Models\Messaging\Conversation;
use App\Models\Messaging\Message;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class ConversationActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_retrying_the_first_message_uses_the_same_conversation_and_delivery(): void
    {
        $candidate = $this->seeker();
        $employer = $this->employer();
        $job = JobListing::factory()->for($employer->company)->create();
        Application::factory()->for($job, 'job')->for($candidate, 'user')->create();
        Sanctum::actingAs($employer);

        $data = ['seeker_id' => $candidate->id, 'job_listing_id' => $job->id, 'message' => 'First message', 'client_nonce' => 'first-send'];
        $initial = $this->postJson('/api/conversations', $data)->assertCreated();
        $this->postJson('/api/conversations', $data)->assertOk()
            ->assertJsonPath('conversation.id', $initial->json('conversation.id'))
            ->assertJsonPath('message.id', $initial->json('message.id'));
        $this->postJson('/api/conversations', [...$data, 'message' => 'Changed message'])->assertConflict();

        $this->assertDatabaseCount(Conversation::class, 1);
        $this->assertDatabaseCount(Message::class, 1);
    }
}
