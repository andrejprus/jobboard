<?php

namespace Tests\Feature\Content;

use App\Models\ContentManagement\ContactMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class PublicContactTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLIC_PATH = '/api/v1/public/contact';

    private const ADMIN_PATH = '/api/v1/admin/contact-messages';

    public function test_a_guest_can_deliver_a_valid_message_and_only_moderators_can_read_or_resolve_it(): void
    {
        $message = [
            'name' => 'Contact Fixture',
            'email' => 'contact@example.test',
            'message' => 'Can you help me with a vacancy?',
            'resolved_at' => '2025-01-01',
        ];
        $this->postJson(self::PUBLIC_PATH, $message)->assertCreated()->assertExactJson(['data' => ['received' => true]]);
        $id = DB::table('contact_messages')->value('id');
        $this->assertDatabaseHas('contact_messages', ['id' => $id, 'resolved_at' => null]);

        $this->assertSame($message['email'], ContactMessage::findOrFail($id)->email);
        $this->assertNotSame($message['email'], DB::table('contact_messages')->value('email'));

        $this->getJson(self::ADMIN_PATH)->assertUnauthorized();
        Sanctum::actingAs($this->employer());
        $this->getJson(self::ADMIN_PATH)->assertForbidden();
        $this->patchJson(self::ADMIN_PATH.'/'.$id.'/resolve')->assertForbidden();

        Sanctum::actingAs($this->admin());
        $this->getJson(self::ADMIN_PATH)->assertOk()
            ->assertJsonPath('data.0.message', $message['message'])
            ->assertJsonPath('data.0.resolved_at', null);
        $resolved = $this->patchJson(self::ADMIN_PATH.'/'.$id.'/resolve')->assertOk()->json('data.resolved_at');
        $this->assertIsString($resolved);
        $this->patchJson(self::ADMIN_PATH.'/'.$id.'/resolve')->assertOk()->assertJsonPath('data.resolved_at', $resolved);
        $this->getJson(self::ADMIN_PATH)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::ADMIN_PATH.'?status=resolved&page=1')->assertOk()->assertJsonPath('data.0.id', $id);
    }

    public function test_contact_validation_limits_and_submission_quota(): void
    {
        $this->postJson(self::PUBLIC_PATH, ['name' => '', 'email' => 'invalid', 'message' => str_repeat('a', 4001)],
            ['REMOTE_ADDR' => '192.0.2.1'])->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'message']);

        $message = ['name' => 'Contact Fixture', 'email' => 'contact@example.test', 'message' => 'Test message'];
        foreach (range(1, 5) as $attempt) {
            $this->postJson(self::PUBLIC_PATH, $message, ['REMOTE_ADDR' => '192.0.2.2'])->assertCreated();
        }
        $this->postJson(self::PUBLIC_PATH, $message, ['REMOTE_ADDR' => '192.0.2.2'])->assertTooManyRequests();
        $this->assertDatabaseCount('contact_messages', 5);
    }
}
