<?php

namespace Tests\Feature;

use App\Models\Jobs\JobListing;
use App\Models\Messaging\Conversation;
use App\Models\Messaging\Message;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_employer_starts_a_conversation_with_a_seeker(): void
    {
        $employer = $this->employer();
        $seeker = $this->seeker();
        $job = JobListing::factory()->for($employer->company)->create();
        Sanctum::actingAs($employer);

        $response = $this->postJson('/api/conversations', [
            'seeker_id' => $seeker->id,
            'job_listing_id' => $job->id,
            'message' => 'Hi, interested in this role?',
        ]);

        $response->assertCreated()
            ->assertJsonPath('conversation.employer_id', $employer->id)
            ->assertJsonPath('conversation.seeker_id', $seeker->id)
            ->assertJsonPath('conversation.job_listing_id', $job->id)
            ->assertJsonPath('conversation.employer.id', $employer->id)
            ->assertJsonPath('conversation.seeker.id', $seeker->id)
            ->assertJsonPath('conversation.job_listing.id', $job->id)
            ->assertJsonPath('message.content', 'Hi, interested in this role?')
            ->assertJsonPath('message.sender_id', $employer->id)
            ->assertJsonPath('message.sender.id', $employer->id);

        $this->assertDatabaseHas(Message::class, ['conversation_id' => $response->json('conversation.id'), 'sender_id' => $employer->id]);
    }

    public function test_starting_the_same_conversation_again_reuses_it(): void
    {
        $employer = $this->employer();
        $seeker = $this->seeker();
        Sanctum::actingAs($employer);

        $first = $this->postJson('/api/conversations', ['seeker_id' => $seeker->id, 'message' => 'One'])->assertCreated();
        $second = $this->postJson('/api/conversations', ['seeker_id' => $seeker->id, 'job_listing_id' => null, 'message' => 'Two'])->assertCreated();

        $this->assertSame($first->json('conversation.id'), $second->json('conversation.id'));
        $this->assertNull($second->json('conversation.job_listing_id'));
        $this->assertSame(1, Conversation::count());
        $this->assertSame(2, Message::count());
    }

    public function test_regression_chat_requires_a_real_seeker_and_the_employers_own_job(): void
    {
        $employer = $this->employer();
        $otherEmployer = $this->employer();
        $seeker = $this->seeker();
        $foreignJob = JobListing::factory()->for($otherEmployer->company)->create();
        Sanctum::actingAs($employer);

        $this->postJson('/api/conversations', ['seeker_id' => $otherEmployer->id, 'message' => 'Hi'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['seeker_id' => 'The selected user is not a job seeker.']);

        $this->postJson('/api/conversations', ['seeker_id' => 999, 'message' => 'Hi'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['seeker_id']);

        $this->postJson('/api/conversations', ['seeker_id' => $seeker->id, 'job_listing_id' => $foreignJob->id, 'message' => 'Hi'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['job_listing_id' => 'The selected job does not belong to your company.']);

        $this->postJson('/api/conversations', ['seeker_id' => $seeker->id, 'job_listing_id' => 999, 'message' => 'Hi'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['job_listing_id']);

        $this->assertSame(0, Conversation::count());
    }

    public function test_an_employer_without_a_company_cannot_reference_any_job(): void
    {
        $job = JobListing::factory()->create();
        Sanctum::actingAs($this->employerWithoutCompany());

        $this->postJson('/api/conversations', ['seeker_id' => $this->seeker()->id, 'job_listing_id' => $job->id, 'message' => 'Hi'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['job_listing_id']);
    }

    public function test_store_validates_the_message_and_is_for_employers_only(): void
    {
        $seeker = $this->seeker();
        Sanctum::actingAs($this->employer());
        $this->postJson('/api/conversations', ['seeker_id' => $seeker->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['message']);

        Sanctum::actingAs($seeker);
        $this->postJson('/api/conversations', ['seeker_id' => $seeker->id, 'message' => 'Hi'])
            ->assertForbidden()
            ->assertExactJson(['message' => 'This action is only available to employers.']);

        $this->assertSame(0, Conversation::count());
    }

    public function test_index_lists_the_users_conversations_by_latest_activity_with_the_last_message(): void
    {
        $seeker = $this->seeker();
        $older = Conversation::factory()->create(['seeker_id' => $seeker->id]);
        $newer = Conversation::factory()->create(['seeker_id' => $seeker->id]);
        Conversation::factory()->create(); // not involving the seeker

        $this->travel(1)->minutes();
        Message::factory()->for($older)->create(['sender_id' => $older->employer_id, 'content' => 'first']);
        $this->travel(1)->minutes();
        Message::factory()->for($newer)->create(['sender_id' => $newer->employer_id, 'content' => 'hello']);
        $this->travel(1)->minutes();
        // A new message bumps the older conversation to the top.
        Message::factory()->for($older)->create(['sender_id' => $seeker->id, 'content' => 'latest reply']);

        Sanctum::actingAs($seeker);
        $this->getJson('/api/conversations')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.id', $older->id)
            ->assertJsonPath('0.employer.id', $older->employer_id)
            ->assertJsonPath('0.seeker.id', $seeker->id)
            ->assertJsonPath('0.job_listing', null)
            ->assertJsonCount(1, '0.messages')
            ->assertJsonPath('0.messages.0.content', 'latest reply')
            ->assertJsonPath('1.id', $newer->id)
            ->assertJsonPath('1.messages.0.content', 'hello');

        Sanctum::actingAs($older->employer);
        $this->getJson('/api/conversations')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $older->id);
    }

    public function test_show_returns_messages_oldest_first_to_participants_only(): void
    {
        $conversation = Conversation::factory()->create();
        $first = Message::factory()->for($conversation)->create(['content' => 'first', 'created_at' => now()->subMinute()]);
        Message::factory()->for($conversation)->create(['sender_id' => $conversation->seeker_id, 'content' => 'second']);

        Sanctum::actingAs($conversation->seeker);
        $this->getJson("/api/conversations/{$conversation->id}")
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.id', $first->id)
            ->assertJsonPath('0.sender.id', $conversation->employer_id)
            ->assertJsonPath('1.content', 'second')
            ->assertJsonPath('1.sender.id', $conversation->seeker_id);

        Sanctum::actingAs($conversation->employer);
        $this->getJson("/api/conversations/{$conversation->id}")->assertOk()->assertJsonCount(2);

        Sanctum::actingAs($this->seeker());
        $this->getJson("/api/conversations/{$conversation->id}")
            ->assertForbidden()
            ->assertExactJson(['message' => 'You are not part of this conversation.']);

        $this->getJson('/api/conversations/999')->assertNotFound();
    }

    public function test_send_message_adds_a_message_for_participants_only(): void
    {
        $conversation = Conversation::factory()->create();

        Sanctum::actingAs($conversation->seeker);
        $this->postJson("/api/conversations/{$conversation->id}/messages", ['content' => 'Thanks!'])
            ->assertCreated()
            ->assertJsonPath('content', 'Thanks!')
            ->assertJsonPath('conversation_id', $conversation->id)
            ->assertJsonPath('sender_id', $conversation->seeker_id)
            ->assertJsonPath('sender.id', $conversation->seeker_id);

        $this->postJson("/api/conversations/{$conversation->id}/messages", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['content']);

        Sanctum::actingAs($this->employer());
        $this->postJson("/api/conversations/{$conversation->id}/messages", ['content' => 'Intrusion'])
            ->assertForbidden()
            ->assertExactJson(['message' => 'You are not part of this conversation.']);

        $this->assertSame(['Thanks!'], $conversation->messages()->pluck('content')->all());
    }

    public function test_chat_routes_require_authentication(): void
    {
        $conversation = Conversation::factory()->create();

        $this->getJson('/api/conversations')->assertUnauthorized();
        $this->postJson('/api/conversations', [])->assertUnauthorized();
        $this->getJson("/api/conversations/{$conversation->id}")->assertUnauthorized();
        $this->postJson("/api/conversations/{$conversation->id}/messages", ['content' => 'x'])->assertUnauthorized();
    }
}
