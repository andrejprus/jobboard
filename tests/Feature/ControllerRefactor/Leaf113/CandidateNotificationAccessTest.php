<?php

namespace Tests\Feature\ControllerRefactor\Leaf113;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class CandidateNotificationAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_candidates_can_only_list_and_mark_their_own_notifications(): void
    {
        $candidate = $this->seeker();
        $other = $this->seeker();
        $id = DB::table('cabinet_notifications')->insertGetId([
            'user_id' => $candidate->id, 'title' => 'Application received', 'message' => 'Your application was sent.',
            'created_at' => now(),
        ]);
        $path = '/api/v1/candidate/notifications';

        Sanctum::actingAs($other);
        $this->getJson($path)->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.unread', 0);
        $this->patchJson($path.'/'.$id.'/read')->assertNotFound();

        Sanctum::actingAs($candidate);
        $this->getJson($path)->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('meta.unread', 1);
        $this->patchJson($path.'/'.$id.'/read')->assertOk()->assertExactJson(['data' => ['read' => true]]);
        $firstRead = DB::table('cabinet_notifications')->where('id', $id)->value('read_at');
        $this->assertNotNull($firstRead);

        $this->travel(2)->minutes();
        $this->patchJson($path.'/'.$id.'/read')->assertOk();
        $this->assertDatabaseHas('cabinet_notifications', ['id' => $id, 'read_at' => $firstRead]);
        $this->getJson($path)->assertOk()->assertJsonPath('meta.unread', 0);
    }
}
