<?php

namespace Tests\Unit\Cabinets;

use App\Enums\Identity\AdminLevel;
use App\Enums\Moderation\ReportTarget;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use Tests\TestCase;

class UserCabinetTest extends TestCase
{
    private function user(array $attributes): User
    {
        return (new User)->forceFill($attributes);
    }

    public function test_cabinet_is_admin_first_then_the_role_with_seeker_mapped_to_candidate(): void
    {
        $this->assertSame('admin', $this->user(['role' => 'seeker', 'is_admin' => true])->cabinet());
        $this->assertSame('admin', $this->user(['role' => 'employer', 'is_admin' => true])->cabinet());
        $this->assertSame('employer', $this->user(['role' => 'employer', 'is_admin' => false])->cabinet());
        $this->assertSame('candidate', $this->user(['role' => 'seeker', 'is_admin' => false])->cabinet());
        $this->assertSame('candidate', $this->user(['role' => 'seeker'])->cabinet());
        $this->assertSame('', (new User)->cabinet());
    }

    public function test_role_helpers_are_false_for_admins_whatever_their_stored_role(): void
    {
        foreach (['seeker', 'employer'] as $role) {
            $admin = $this->user(['role' => $role, 'is_admin' => true]);

            $this->assertTrue($admin->isAdmin());
            $this->assertFalse($admin->isEmployer());
            $this->assertFalse($admin->isSeeker());
        }

        $this->assertFalse($this->user(['role' => 'employer'])->isAdmin());
        $this->assertFalse((new User)->isAdmin());
    }

    public function test_blocked_state_and_admin_level_casts(): void
    {
        $this->assertFalse((new User)->isBlocked());
        $this->assertTrue($this->user(['blocked_at' => now()])->isBlocked());
        $this->assertSame(AdminLevel::Moderator, $this->user(['admin_level' => 'moderator'])->admin_level);
        $this->assertNull((new User)->admin_level);
    }

    public function test_internal_columns_never_serialize(): void
    {
        $user = $this->user([
            'name' => 'A', 'email' => 'a@example.com', 'password' => 'x', 'remember_token' => 'x',
            'is_admin' => true, 'admin_level' => 'owner', 'blocked_at' => now(), 'blocked_reason' => 'spam',
            'last_login_at' => now(), 'two_factor_secret' => 'x', 'two_factor_recovery_codes' => 'x',
        ]);

        $this->assertSame(['name', 'email'], array_keys($user->toArray()));
    }

    public function test_report_targets_map_to_the_whitelisted_models(): void
    {
        $this->assertSame(JobListing::class, ReportTarget::Job->modelClass());
        $this->assertSame(Company::class, ReportTarget::Company->modelClass());
        $this->assertSame(User::class, ReportTarget::User->modelClass());
        $this->assertNull(ReportTarget::tryFrom('conversation'));
    }
}
