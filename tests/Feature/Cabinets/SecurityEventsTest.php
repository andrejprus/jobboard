<?php

namespace Tests\Feature\Cabinets;

use App\Models\Security\SecurityEvent;
use App\Services\Security\SecurityEventRecorder;
use App\Enums\Security\SecurityEventType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SecurityEventsTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'hunter2-S3cret!';

    private function assertNoSecretStored(): void
    {
        $dump = json_encode(DB::table('security_events')->get()->all());
        $this->assertStringNotContainsString(self::PASSWORD, $dump);
        $this->assertStringNotContainsString('hunter2', $dump);
    }

    public function test_a_failed_login_of_a_known_account_is_recorded_without_the_password(): void
    {
        $user = $this->seeker(['email' => 'candidate@example.com', 'password' => 'password']);

        $this->withHeaders(['User-Agent' => 'PHPUnit Browser/1.0'])
            ->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->postJson('/api/login', ['email' => 'candidate@example.com', 'password' => self::PASSWORD])
            ->assertUnprocessable();

        $event = SecurityEvent::sole();
        $this->assertSame(SecurityEventType::LoginFailed, $event->type);
        $this->assertSame($user->id, $event->user_id);
        $this->assertSame('candidate@example.com', $event->email);
        $this->assertSame('203.0.113.7', $event->ip);
        $this->assertSame('PHPUnit Browser/1.0', $event->user_agent);
        $this->assertSame(['reason' => 'bad_password'], $event->meta);
        $this->assertNotNull($event->created_at);
        $this->assertNoSecretStored();
    }

    public function test_a_failed_login_of_an_unknown_address_is_recorded_too(): void
    {
        $this->postJson('/api/login', ['email' => 'Nobody@Example.com', 'password' => self::PASSWORD])->assertUnprocessable();

        $event = SecurityEvent::sole();
        $this->assertSame(SecurityEventType::LoginFailed, $event->type);
        $this->assertNull($event->user_id);
        $this->assertSame('nobody@example.com', $event->email);
        $this->assertSame(['reason' => 'unknown_email'], $event->meta);
        $this->assertNoSecretStored();
    }

    public function test_a_successful_login_logout_and_a_blocked_login_are_recorded(): void
    {
        $user = $this->seeker(['email' => 'candidate@example.com', 'password' => self::PASSWORD]);

        $login = $this->postJson('/api/login', ['email' => 'candidate@example.com', 'password' => self::PASSWORD])->assertOk();
        $event = SecurityEvent::sole();
        $this->assertSame(SecurityEventType::LoginSucceeded, $event->type);
        $this->assertSame($user->id, $event->user_id);
        $this->assertSame('candidate@example.com', $event->email);
        $this->assertNull($event->meta);

        $this->forgetAuthentication();
        $this->withToken($login->json('token'))->postJson('/api/logout')->assertOk();
        $logout = SecurityEvent::latest('id')->first();
        $this->assertSame(SecurityEventType::Logout, $logout->type);
        $this->assertSame($user->id, $logout->user_id);
        $this->assertNull($logout->email);

        $user->forceFill(['blocked_at' => now()])->save();
        $this->forgetAuthentication();
        $this->postJson('/api/login', ['email' => 'candidate@example.com', 'password' => self::PASSWORD])->assertForbidden();
        $blocked = SecurityEvent::latest('id')->first();
        $this->assertSame(SecurityEventType::LoginFailed, $blocked->type);
        $this->assertSame(['reason' => 'account_suspended'], $blocked->meta);

        $this->assertSame(3, SecurityEvent::count());
        $this->assertNoSecretStored();
    }

    public function test_invalid_login_input_is_not_an_attempt(): void
    {
        $this->postJson('/api/login', ['email' => 'not-an-email'])->assertUnprocessable();

        $this->assertDatabaseCount('security_events', 0);
    }

    public function test_repeated_failed_logins_are_throttled_and_recorded(): void
    {
        $this->seeker(['email' => 'candidate@example.com', 'password' => 'password']);

        foreach (range(1, 5) as $attempt) {
            $this->postJson('/api/login', ['email' => 'candidate@example.com', 'password' => "wrong-{$attempt}"])->assertUnprocessable();
        }

        $this->postJson('/api/login', ['email' => 'candidate@example.com', 'password' => 'another-invalid-password'])->assertTooManyRequests();
        $this->assertSame(5, SecurityEvent::where('type', SecurityEventType::LoginFailed->value)->count());
        $this->assertSame(1, SecurityEvent::where('type', SecurityEventType::Lockout->value)->count());
    }

    public function test_the_recorder_strips_secrets_from_meta_and_truncates_long_values(): void
    {
        $request = Request::create('/api/anything', 'POST', server: ['REMOTE_ADDR' => '198.51.100.9', 'HTTP_USER_AGENT' => str_repeat('a', 400)]);
        $recorder = new SecurityEventRecorder($request);

        $event = $recorder->record(SecurityEventType::TokenCreated, null, str_repeat('E', 300), [
            'name' => 'auth_token', 'token' => 'abc', 'password' => 'x', 'nested' => ['api_key' => 'x', 'ok' => 1],
        ]);

        $this->assertSame(['name' => 'auth_token', 'nested' => ['ok' => 1]], $event->fresh()->meta);
        $this->assertSame(255, mb_strlen($event->email));
        $this->assertSame(255, mb_strlen($event->user_agent));
        $this->assertSame('198.51.100.9', $event->ip);
    }

    public function test_events_are_append_only(): void
    {
        $event = SecurityEvent::factory()->create();

        $this->assertNull(SecurityEvent::UPDATED_AT);
        $this->assertFalse(Schema::hasColumn('security_events', 'updated_at'));
        $this->assertInstanceOf(SecurityEventType::class, $event->type);

        $this->expectException(\LogicException::class);
        $event->update(['email' => 'changed@example.com']);
    }

    public function test_events_cannot_be_deleted_through_the_model_but_may_be_pruned_by_a_query(): void
    {
        $event = SecurityEvent::factory()->create();

        try {
            $event->delete();
            $this->fail('deleting a security event through the model must throw');
        } catch (\LogicException) {
            $this->assertModelExists($event);
        }

        $this->assertSame(1, SecurityEvent::query()->where('id', $event->id)->delete());
    }

    public function test_the_event_belongs_to_its_user_and_survives_the_user(): void
    {
        $event = SecurityEvent::factory()->create();
        $user = $event->user;
        $this->assertSame($user->id, $event->user->id);

        $user->delete();
        $this->assertNull($event->fresh()->user_id);
    }

    public function test_logout_of_a_session_records_the_user(): void
    {
        $user = $this->seeker();
        Sanctum::actingAs($user);

        $this->postJson('/api/logout')->assertOk();

        $this->assertSame($user->id, SecurityEvent::sole()->user_id);
    }
}
