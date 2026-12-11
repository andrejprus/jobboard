<?php

namespace Tests\Feature\Cabinets;

use App\Enums\Identity\UserRole;
use App\Models\Jobs\JobListing;
use App\Models\Messaging\Conversation;
use App\Models\Settings\UserSetting;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CabinetIdentityTest extends TestCase
{
    use RefreshDatabase;

    public function test_cabinet_of_persisted_users_and_the_admin_precedence(): void
    {
        $this->assertSame('candidate', $this->seeker()->cabinet());
        $this->assertSame('employer', $this->employer()->cabinet());

        $admin = $this->admin();
        $this->assertSame('admin', $admin->cabinet());
        $this->assertSame(UserRole::Employer, $admin->role, 'the stored role of an admin is only a placeholder');
        $this->assertTrue($admin->fresh()->isAdmin());
        $this->assertSame('owner', $admin->fresh()->admin_level->value);

        // Admin wins over any stored role.
        $this->assertSame('admin', User::factory()->admin()->create(['role' => 'seeker'])->cabinet());
        $this->assertSame('admin', $this->admin('moderator')->cabinet());
    }

    public function test_admin_columns_are_not_mass_assignable(): void
    {
        $user = User::create([
            'name' => 'Mallory', 'email' => 'mallory@example.com', 'password' => 'secret-password', 'role' => 'seeker',
            'is_admin' => true, 'admin_level' => 'owner', 'blocked_at' => now(), 'blocked_reason' => 'x', 'last_login_at' => now(),
        ])->fresh();

        $this->assertFalse($user->isAdmin());
        $this->assertNull($user->admin_level);
        $this->assertNull($user->blocked_at);
        $this->assertNull($user->blocked_reason);
        $this->assertNull($user->last_login_at);

        $user->update(['is_admin' => true, 'admin_level' => 'owner']);
        $this->assertFalse($user->fresh()->isAdmin());
        $this->assertSame(UserRole::Seeker, $user->fresh()->role);
    }

    public function test_registration_accepts_only_seeker_and_employer_and_ignores_admin_fields(): void
    {
        $registration = [
            'name' => 'Mallory Example', 'email' => 'mallory@example.com',
            'password' => 'secret-password', 'password_confirmation' => 'secret-password',
            'preferred_locale' => 'en', 'country_code' => 'lt', 'terms_accepted' => true,
        ];

        $this->postJson('/api/register', [...$registration, 'role' => 'admin'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['role']);
        $this->postJson('/api/register', [...$registration, 'role' => 'candidate'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['role']);
        $this->assertDatabaseCount(User::class, 0);

        $this->postJson('/api/register', [...$registration, 'role' => 'seeker', 'is_admin' => 1, 'admin_level' => 'owner'])
            ->assertCreated()
            ->assertJsonPath('user.cabinet', 'candidate')
            ->assertJsonPath('user.abilities', config('cabinets.candidate.abilities'));

        $user = User::where('email', 'mallory@example.com')->firstOrFail();
        $this->assertFalse($user->isAdmin());
        $this->assertNull($user->admin_level);
    }

    public function test_admins_are_invisible_to_the_role_based_queries_and_scopes(): void
    {
        $candidate = $this->seeker();
        $employer = $this->employer();
        $admin = $this->admin();
        // Even an admin whose stored role is seeker (set by hand) never counts as a candidate.
        $seekerAdmin = User::factory()->admin()->create(['role' => 'seeker']);

        $this->assertSame([$candidate->id], User::candidates()->pluck('id')->all());
        $this->assertSame([$employer->id], User::employers()->pluck('id')->all());
        $this->assertSame([$candidate->id], User::discoverableByEmployers()->pluck('id')->all());
        $this->assertNotContains($admin->id, User::where('role', 'seeker')->pluck('id')->all());
        $this->assertContains($seekerAdmin->id, User::where('role', 'seeker')->pluck('id')->all(), 'only the scopes exclude admins, not a bare role filter');
    }

    public function test_discoverable_candidates_respect_the_profile_visibility_setting(): void
    {
        $visible = $this->seeker();
        $hidden = $this->seeker();
        $explicit = $this->seeker();

        UserSetting::store($hidden, ['profile_visibility' => false]);
        UserSetting::store($explicit, ['profile_visibility' => true, 'notify_messages' => false]);

        $this->assertEqualsCanonicalizing([$visible->id, $explicit->id], User::discoverableByEmployers()->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$visible->id, $hidden->id, $explicit->id], User::candidates()->pluck('id')->all());
    }

    public function test_admins_never_show_up_in_employer_facing_candidate_search_or_chat(): void
    {
        $employer = $this->employer();
        $candidate = $this->seeker(['name' => 'Visible Vera']);
        $admin = $this->admin(attributes: ['name' => 'Hidden Admin']);
        $job = JobListing::factory()->for($employer->company)->create();
        $skill = Skill::factory()->create();
        $job->skills()->attach($skill);
        $candidate->skills()->attach($skill);
        $admin->skills()->attach($skill);

        Sanctum::actingAs($employer);

        $search = $this->getJson('/api/candidates')->assertOk();
        $this->assertSame([$candidate->id], collect($search->json('data'))->pluck('id')->all());
        $this->getJson('/api/candidates?search=Hidden')->assertOk()->assertJsonCount(0, 'data');

        $matches = $this->getJson("/api/jobs/{$job->id}/matches")->assertOk();
        $this->assertSame([$candidate->id], collect($matches->json('candidates.data'))->pluck('id')->all());

        $this->postJson('/api/conversations', ['seeker_id' => $admin->id, 'message' => 'Hello'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['seeker_id']);
        $this->assertDatabaseCount(Conversation::class, 0);

        // The nested user of any employer-facing response carries none of the internal columns.
        $row = collect($search->json('data'))->first();
        foreach (['is_admin', 'admin_level', 'blocked_at', 'blocked_reason', 'last_login_at', 'password'] as $column) {
            $this->assertArrayNotHasKey($column, $row);
        }
    }
}
