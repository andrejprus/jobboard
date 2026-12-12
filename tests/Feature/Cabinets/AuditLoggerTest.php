<?php

namespace Tests\Feature\Cabinets;

use App\Models\Audit\AuditLog;
use App\Models\Companies\Company;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuditLoggerTest extends TestCase
{
    use RefreshDatabase;

    private function logger(?User $actor, string $ip = '203.0.113.5', string $agent = 'Admin Browser'): AuditLogger
    {
        $request = Request::create('/api/admin/x', 'POST', server: ['REMOTE_ADDR' => $ip, 'HTTP_USER_AGENT' => $agent]);
        $request->setUserResolver(fn () => $actor);

        return new AuditLogger($request);
    }

    public function test_it_records_actor_subject_meta_ip_and_user_agent_from_the_request(): void
    {
        $admin = $this->admin();
        $company = Company::factory()->create();

        $log = $this->logger($admin)->record('company.verified', $company, ['note' => 'documents checked']);

        $this->assertSame($admin->id, $log->actor_id);
        $this->assertSame('company.verified', $log->action);
        $this->assertSame((new Company)->getMorphClass(), $log->subject_type);
        $this->assertSame($company->id, $log->subject_id);
        $this->assertSame(['note' => 'documents checked'], $log->fresh()->meta);
        $this->assertSame('203.0.113.5', $log->ip);
        $this->assertSame('Admin Browser', $log->user_agent);
        $this->assertNotNull($log->fresh()->created_at);
        $this->assertTrue($log->actor->is($admin));
        $this->assertTrue($log->subject->is($company));
    }

    public function test_it_works_without_an_actor_a_subject_or_meta_and_strips_secrets(): void
    {
        $log = $this->logger(null)->record('system.maintenance');

        $this->assertNull($log->actor_id);
        $this->assertNull($log->subject_type);
        $this->assertNull($log->subject_id);
        $this->assertNull($log->fresh()->meta);

        $log = $this->logger($this->admin())->record('user.blocked', null, ['reason' => 'spam', 'password' => 'x', 'api_token' => 'y', 'auth' => ['secret' => 'z', 'kept' => 1]]);
        $this->assertSame(['reason' => 'spam', 'auth' => ['kept' => 1]], $log->fresh()->meta);
        $this->assertStringNotContainsString('"password"', json_encode(AuditLog::all()));
    }

    public function test_user_agents_are_truncated_to_the_column_size(): void
    {
        $log = $this->logger(null, agent: str_repeat('x', 400))->record('a.b');

        $this->assertSame(255, mb_strlen($log->user_agent));
    }

    public function test_sensitive_actions_need_a_justification_and_are_flagged(): void
    {
        $admin = $this->admin();
        $candidate = $this->seeker();

        $log = $this->logger($admin)->recordSensitive('candidate.pii_viewed', $candidate, '  Complaint #42 needs the contact data  ', ['fields' => ['email']]);

        $this->assertSame([
            'fields' => ['email'],
            'justification' => 'Complaint #42 needs the contact data',
            'sensitive' => true,
        ], $log->fresh()->meta);

        foreach (['', '   ', 'too short'] as $justification) {
            try {
                $this->logger($admin)->recordSensitive('candidate.pii_viewed', $candidate, $justification);
                $this->fail("a justification of [{$justification}] must be refused");
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('justification', $e->getMessage());
            }
        }

        $this->assertSame(1, AuditLog::count());
        $this->assertSame('required|string|min:10|max:500', AuditLogger::JUSTIFICATION_RULE);
    }

    public function test_the_container_builds_a_logger_that_reads_the_current_request(): void
    {
        $admin = $this->admin();
        Route::middleware(['api', 'auth:sanctum'])->post('/api/_probe/audit', function (AuditLogger $audit) {
            return response()->json(['id' => $audit->record('probe.ran', null, ['x' => 1])->id]);
        });

        Sanctum::actingAs($admin);
        $id = $this->withHeaders(['User-Agent' => 'Probe/1'])->postJson('/api/_probe/audit')->assertOk()->json('id');

        $log = AuditLog::findOrFail($id);
        $this->assertSame($admin->id, $log->actor_id);
        $this->assertSame('Probe/1', $log->user_agent);
        $this->assertNotNull($log->ip);
    }

    public function test_rows_are_immutable_through_the_model(): void
    {
        $log = AuditLog::factory()->create();

        $this->assertNull(AuditLog::UPDATED_AT);
        $this->assertFalse(Schema::hasColumn((new AuditLog)->getTable(), 'updated_at'));

        try {
            $log->update(['action' => 'tampered']);
            $this->fail('updating an audit log must throw');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        try {
            $log->delete();
            $this->fail('deleting an audit log must throw');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('cannot be deleted', $e->getMessage());
        }

        $this->assertNotSame('tampered', $log->fresh()->action);
        $this->assertModelExists($log);
    }

    public function test_the_log_outlives_its_actor(): void
    {
        $log = AuditLog::factory()->create();
        $log->actor->delete();

        $this->assertNull($log->fresh()->actor_id);
        $this->assertModelExists($log);
        $this->assertNotNull($log->fresh()->subject);
    }
}
