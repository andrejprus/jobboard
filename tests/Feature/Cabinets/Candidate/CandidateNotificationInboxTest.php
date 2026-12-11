<?php

namespace Tests\Feature\Cabinets\Candidate;

use App\Enums\Identity\DeviceTokenAbility;
use App\Models\Notifications\CabinetNotification;
use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class CandidateNotificationInboxTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/candidate/notifications';

    public function test_unread_filter_keeps_the_account_count_and_supports_both_pagination_modes(): void
    {
        $candidate = $this->seeker();
        $first = $this->notice($candidate);
        $this->notice($candidate, read: true);
        $last = $this->notice($candidate);
        $this->notice($this->seeker());

        Sanctum::actingAs($candidate);
        $this->getJson(self::API.'?unread=0')
            ->assertOk()->assertJsonCount(3, 'data')->assertJsonPath('meta.unread', 2);
        $this->getJson(self::API.'?unread=1')
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.unread', 2)->assertJsonPath('data.0.id', $last)
            ->assertJsonPath('data.1.id', $first)->assertJsonMissingPath('data.0.user_id');
        $page = $this->getJson(self::API.'?unread=1&limit=1')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $last)
            ->assertJsonPath('meta.unread', 2);
        $cursor = $page->json('meta.next_cursor');
        $this->assertIsString($cursor);
        $this->getJson(self::API.'?unread=1&limit=1&cursor='.urlencode($cursor))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first)
            ->assertJsonPath('meta.unread', 2)->assertJsonPath('meta.next_cursor', null);
        $this->getJson(self::API.'?unread[]=1')->assertUnprocessable()->assertJsonValidationErrors('unread');
        $this->getJson(self::API.'?unread=other')->assertUnprocessable()->assertJsonValidationErrors('unread');
    }

    public function test_marking_all_as_read_updates_only_owned_unread_rows_and_preserves_read_timestamps(): void
    {
        $candidate = $this->seeker();
        $previouslyRead = $this->notice($candidate, read: true);
        $foreign = $this->notice($this->seeker());
        $owned = [];
        for ($entry = 0; $entry < 25; $entry++) {
            $owned[] = $this->notice($candidate);
        }
        $original = $this->readTimes([$previouslyRead])->first();

        Sanctum::actingAs($candidate);
        $this->freezeSecond();
        DB::enableQueryLog();
        try {
            $this->patchJson(self::API.'/read-all')->assertOk()->assertExactJson(['data' => ['read' => true]]);
            $inboxQueries = collect(DB::getQueryLog())->pluck('query')->filter(
                static fn (string $query): bool => str_contains($query, '"cabinet_notifications"'),
            );
            $this->assertCount(1, $inboxQueries);
            $this->assertStringStartsWith('update ', $inboxQueries->first());
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->assertSame([now()->toDateTimeString()], $this->readTimes($owned)->unique()->values()->all());
        $this->assertSame($original, $this->readTimes([$previouslyRead])->first());
        $this->assertDatabaseHas(CabinetNotification::class, ['id' => $foreign, 'read_at' => null]);
        $this->getJson(self::API.'?unread=1&limit=1')
            ->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.unread', 0);

        $firstRead = $this->readTimes($owned)->first();
        $this->travel(2)->minutes();
        $this->patchJson(self::API.'/read-all')->assertOk()->assertExactJson(['data' => ['read' => true]]);
        $this->assertSame([$firstRead], $this->readTimes($owned)->unique()->values()->all());
    }

    public function test_marking_all_as_read_requires_the_candidate_audience(): void
    {
        $path = self::API.'/read-all';
        $this->patchJson($path)->assertUnauthorized();

        Sanctum::actingAs($this->employer());
        $this->patchJson($path)->assertForbidden();
    }

    public function test_candidate_read_only_device_token_cannot_mark_all_as_read(): void
    {
        $candidate = $this->seeker();
        $notice = $this->notice($candidate);
        $token = $candidate->createToken('Read-only test device', [DeviceTokenAbility::CandidateRead->value]);

        $this->withToken($token->plainTextToken)->getJson(self::API)->assertOk()->assertJsonPath('meta.unread', 1);
        $this->patchJson(self::API.'/read-all')->assertForbidden();
        $this->assertDatabaseHas(CabinetNotification::class, ['id' => $notice, 'read_at' => null]);
    }

    private function notice(User $candidate, bool $read = false): int
    {
        return CabinetNotification::query()->insertGetId([
            'user_id' => $candidate->id,
            'title' => 'Application received',
            'message' => 'Your application was sent.',
            'created_at' => now()->subMinutes(10),
            'read_at' => $read ? now()->subMinutes(5) : null,
        ]);
    }

    private function readTimes(array $ids): Collection
    {
        return CabinetNotification::query()->whereIn('id', $ids)->pluck('read_at');
    }
}
