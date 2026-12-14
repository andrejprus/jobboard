<?php

namespace Tests\Feature\Cabinets\Admin;

use App\Enums\Identity\AdminLevel;
use App\Models\Audit\AuditLog;
use App\Models\Users\User;
use App\Notifications\Identity\ResetPasswordMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class AdminAccountManagementTest extends TestCase
{
    use RefreshDatabase;

    private const USERS = '/api/v1/admin/users';

    private const NAME = ['first_name' => 'Aistė Marija', 'last_name' => 'Žukauskaitė'];

    private const CANDIDATE = [...self::NAME, 'email' => 'Aiste@example.test', 'role' => 'candidate'];

    public function test_private_candidate_creation_and_name_update_are_visible_in_both_catalogs(): void
    {
        Notification::fake();
        Sanctum::actingAs($owner = $this->admin());
        $created = $this->postJson(self::USERS, self::CANDIDATE)->assertCreated()
            ->assertJsonPath('data.email', 'aiste@example.test')->assertJsonPath('data.email_verified', false)
            ->assertJsonPath('data.role', 'candidate')->assertJsonMissingPath('data.password');
        $id = $created->json('data.id');
        $candidate = User::query()->findOrFail($id);
        $this->assertNull($candidate->terms_accepted_at);
        $this->assertFalse((bool) $candidate->marketing_opt_in);
        $this->assertFalse(User::query()->discoverableByEmployers()->whereKey($id)->exists());
        $this->assertSame(self::NAME['first_name'], $candidate->careerProfile->data['first_name']);
        $this->getJson('/api/v1/admin/candidates?'.http_build_query(['search' => 'Aistė']))->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.visibility', 'private');

        $profile = $candidate->careerProfile;
        $profile->update(['data' => [...$profile->data, 'headline' => 'Preserved']]);
        $change = ['first_name' => 'Ona Marija', 'last_name' => 'Petraitė'];
        $url = self::USERS.'/'.$id;
        $this->putJson($url, $change)->assertOk()->assertJsonPath('data.first_name', 'Ona Marija');
        $this->putJson($url, $change)->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('data.name', 'Ona Marija Petraitė');
        $this->getJson('/api/v1/admin/candidates/'.$id)->assertOk()->assertJsonPath('data.name', 'Ona Marija Petraitė');
        $this->assertSame('Preserved', $profile->refresh()->data['headline']);
        $this->assertSame('Petraitė', $profile->data['last_name']);
        $this->assertSame('Ona Marija', $candidate->refresh()->first_name);
        $entries = AuditLog::query()->where('actor_id', $owner->id)->where('subject_id', $id)->orderBy('id')->get();
        $this->assertSame(['user.created', 'user.renamed'], $entries->pluck('action')->all());
        $this->assertStringNotContainsString('example.test', $entries->toJson());
        $this->assertStringNotContainsString('Marija', $entries->toJson());
        Notification::assertNothingSent();
    }

    public function test_employer_creation_and_validation_protect_identity_and_prevent_duplicates(): void
    {
        Sanctum::actingAs($this->admin());
        $payload = [...self::CANDIDATE, 'role' => 'employer'];
        $id = $this->postJson(self::USERS, $payload)->assertCreated()
            ->assertJsonPath('data.role', 'employer')->assertJsonPath('data.first_name', self::NAME['first_name'])
            ->assertJsonPath('data.companies', [])->json('data.id');
        $url = self::USERS.'/'.$id;
        $this->postJson(self::USERS, [...$payload, 'email' => 'AISTE@example.test'])->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson(self::USERS, [...self::NAME, 'email' => 'invalid', 'role' => 'admin', 'password' => 'test'])
            ->assertUnprocessable()->assertJsonValidationErrors(['email', 'role', 'password']);
        $this->putJson($url, [...self::NAME, 'role' => 'admin', 'admin_level' => 'owner', 'email' => 'other@example.test'])
            ->assertUnprocessable()->assertJsonValidationErrors(['email', 'role', 'admin_level']);
        $this->putJson($url, ['first_name' => '', 'last_name' => str_repeat('a', 101)])->assertUnprocessable()
            ->assertJsonValidationErrors(['first_name', 'last_name']);
        $this->putJson($url, [...self::NAME, 'last_name' => 'Petraitė'])->assertOk()
            ->assertJsonPath('data.last_name', 'Petraitė')->assertJsonPath('data.email', 'aiste@example.test');
        $this->assertFalse(User::query()->findOrFail($id)->careerProfile()->exists());
        $this->assertSame(1, AuditLog::query()->where('action', 'user.created')->count());
    }

    public function test_only_the_mailbox_owner_can_set_the_initial_password_through_normal_recovery(): void
    {
        Notification::fake();
        Sanctum::actingAs($this->admin());
        $id = $this->postJson(self::USERS, self::CANDIDATE)->assertCreated()->json('data.id');
        $candidate = User::query()->findOrFail($id);
        Notification::assertNothingSent();
        Auth::forgetGuards();
        $this->postJson('/api/v1/account/forgot-password', ['email' => $candidate->email])->assertOk();
        $link = Notification::sent($candidate, ResetPasswordMail::class)->sole();
        $reset = ['email' => $candidate->email, 'password' => 'a new long password', 'password_confirmation' => 'a new long password'];
        $this->postJson('/api/v1/account/reset-password', [...$reset, 'token' => 'invalid'])->assertUnprocessable();
        $this->postJson('/api/v1/account/reset-password', [...$reset, 'token' => $link->token])->assertOk();
        $this->assertTrue(Hash::check($reset['password'], $candidate->refresh()->password));
        $this->assertNull($candidate->email_verified_at);
    }

    public function test_account_writes_require_management_abilities_and_administrator_accounts_are_protected(): void
    {
        $owner = $this->admin();
        $moderator = $this->admin(AdminLevel::Moderator);
        $candidate = $this->seeker();
        $url = self::USERS.'/'.$candidate->id;
        $delete = ['privacy_request_id' => 1, 'justification' => 'Confirmed privacy request'];
        $this->postJson(self::USERS, self::CANDIDATE)->assertUnauthorized();
        foreach ([$moderator, $candidate, $this->employer()] as $other) {
            Sanctum::actingAs($other);
            $this->postJson(self::USERS, self::CANDIDATE)->assertForbidden();
            $this->putJson($url, self::NAME)->assertForbidden();
            $this->deleteJson($url, $delete)->assertForbidden();
        }

        Sanctum::actingAs($owner);
        foreach ([$owner, $moderator] as $protected) {
            $this->putJson(self::USERS.'/'.$protected->id, self::NAME)->assertForbidden();
            $this->deleteJson(self::USERS.'/'.$protected->id, $delete)->assertForbidden();
        }
        $this->assertSame(0, AuditLog::query()->whereIn('action', ['user.created', 'user.renamed', 'user.account_deleted'])->count());
    }

    public function test_deletion_is_bound_to_the_candidate_and_approved_request_and_repeats_once(): void
    {
        $candidate = $this->seeker();
        $other = $this->seeker();
        $url = self::USERS.'/'.$candidate->id;
        Sanctum::actingAs($candidate);
        $request = $this->postJson('/api/v1/candidate/privacy/requests', ['kind' => 'deletion'])->assertCreated()->json('data.id');
        $payload = ['privacy_request_id' => $request, 'justification' => 'Confirmed privacy request'];
        Sanctum::actingAs($this->admin());
        $this->deleteJson($url, ['justification' => 'short'])->assertUnprocessable()->assertJsonValidationErrors(['privacy_request_id', 'justification']);
        $this->deleteJson($url, $payload)->assertConflict();
        $this->patchJson('/api/v1/admin/privacy-requests/'.$request, ['status' => 'approved', 'note' => 'Confirmed by candidate'])->assertOk();
        $this->deleteJson(self::USERS.'/'.$other->id, $payload)->assertNotFound();
        $this->assertNull($candidate->refresh()->account_deleted_at);
        $this->deleteJson($url, $payload)->assertOk()->assertJsonPath('data.status', 'completed');
        $this->deleteJson($url, $payload)->assertOk()->assertJsonPath('data.id', $request);
        $this->assertNull($other->refresh()->account_deleted_at);
        $this->assertNotNull($candidate->refresh()->account_deleted_at);
        $this->putJson($url, self::NAME)->assertConflict();
        $this->assertSame(1, AuditLog::query()->where('action', 'user.account_deleted')->count());
    }
}
