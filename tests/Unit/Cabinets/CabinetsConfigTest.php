<?php

namespace Tests\Unit\Cabinets;

use App\Enums\Identity\AdminLevel;
use App\Enums\Identity\Cabinet;
use App\Enums\Localization\TranslationPermission;
use App\Models\Users\User;
use App\Services\Identity\Cabinets;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class CabinetsConfigTest extends TestCase
{
    private const ADMIN_ABILITIES = [
        'admin.overview', 'admin.users', 'admin.users.roles', 'admin.users.export', 'admin.users.delete', 'admin.candidates',
        'admin.companies', 'admin.jobs', 'admin.moderation', 'admin.references', 'admin.languages',
        'admin.quality', 'admin.security', 'admin.audit', 'admin.technical', 'admin.avatar-media', 'admin.seo', 'admin.settings',
        'admin.pii', 'admin.messages.review',
    ];

    private function adminAbilities(): array
    {
        return [...self::ADMIN_ABILITIES, ...TranslationPermission::values()];
    }

    private function user(string $role, bool $admin = false, ?string $level = null): User
    {
        return (new User)->forceFill(['id' => 1, 'role' => $role, 'is_admin' => $admin, 'admin_level' => $level]);
    }

    public function test_the_admin_catalogue_holds_exactly_the_documented_abilities(): void
    {
        $this->assertEqualsCanonicalizing($this->adminAbilities(), config('cabinets.admin.abilities'));
        $this->assertEqualsCanonicalizing(['admin.pii', 'admin.messages.review', 'admin.users.delete'], config('cabinets.admin.sensitive'));
    }

    public function test_every_cabinet_has_permissions_and_the_candidate_cabinet_maps_the_legacy_seeker_role(): void
    {
        foreach (Cabinet::cases() as $cabinet) {
            $this->assertNotEmpty(config("cabinets.{$cabinet->value}.abilities"));
        }

        $this->assertSame('seeker', config('cabinets.candidate.legacy_role'));
        $this->assertSame(Cabinet::Candidate, Cabinet::forRole(config('cabinets.candidate.legacy_role')));
        $this->assertSame(Cabinet::Employer, Cabinet::forRole(config('cabinets.employer.legacy_role')));
        $this->assertNull(Cabinet::forRole('admin'));
        $this->assertNull(Cabinet::forRole(null));
    }

    public function test_levels_are_subsets_of_the_catalogue_and_only_the_owner_holds_every_ability(): void
    {
        foreach (AdminLevel::cases() as $level) {
            $abilities = Cabinets::levelAbilities($level);
            $this->assertNotEmpty($abilities, $level->value);
            $this->assertSame([], array_diff($abilities, config('cabinets.admin.abilities')), $level->value);
            $this->assertSame($abilities, array_values(array_unique($abilities)), $level->value);
        }

        $this->assertEqualsCanonicalizing($this->adminAbilities(), Cabinets::levelAbilities(AdminLevel::Owner));

        foreach ([AdminLevel::Moderator, AdminLevel::Technical, AdminLevel::Analyst] as $level) {
            $this->assertSame([], array_intersect(config('cabinets.admin.sensitive'), Cabinets::levelAbilities($level)), $level->value);
        }

        $this->assertContains('admin.technical', Cabinets::levelAbilities(AdminLevel::Technical));
        $this->assertNotContains('admin.technical', Cabinets::levelAbilities(AdminLevel::Moderator));
        $this->assertNotContains('admin.technical', Cabinets::levelAbilities(AdminLevel::Analyst));
        $this->assertContains('admin.moderation', Cabinets::levelAbilities(AdminLevel::Moderator));
        $this->assertNotContains('admin.moderation', Cabinets::levelAbilities(AdminLevel::Technical));
        foreach (AdminLevel::cases() as $level) {
            $this->assertSame($level === AdminLevel::Owner, in_array('admin.seo', Cabinets::levelAbilities($level), true));
        }
        $this->assertSame([], Cabinets::levelAbilities(null));
    }

    public function test_abilities_follow_the_cabinet_and_the_admin_level(): void
    {
        $this->assertSame(config('cabinets.candidate.abilities'), Cabinets::abilitiesFor($this->user('seeker')));
        $this->assertSame(config('cabinets.employer.abilities'), Cabinets::abilitiesFor($this->user('employer')));
        $this->assertSame(Cabinets::levelAbilities(AdminLevel::Moderator), Cabinets::abilitiesFor($this->user('employer', true, 'moderator')));
        $this->assertEqualsCanonicalizing($this->adminAbilities(), Cabinets::abilitiesFor($this->user('seeker', true, 'owner')));

        // Fail closed: an admin without a (known) level and an account without a role hold nothing.
        $this->assertSame([], Cabinets::abilitiesFor($this->user('employer', true)));
        $this->assertSame([], Cabinets::abilitiesFor(new User));
    }

    public function test_every_ability_is_a_gate_that_only_its_cabinet_passes(): void
    {
        foreach (Cabinets::allAbilities() as $ability) {
            $this->assertTrue(Gate::has($ability), $ability);
        }
        $this->assertSame(Cabinets::allAbilities(), array_values(array_unique(Cabinets::allAbilities())));
        $this->assertContains('messages.own', Cabinets::allAbilities());

        $candidate = $this->user('seeker');
        $employer = $this->user('employer');
        $owner = $this->user('employer', true, 'owner');
        $analyst = $this->user('employer', true, 'analyst');

        foreach ($this->adminAbilities() as $ability) {
            $this->assertTrue(Gate::forUser($owner)->allows($ability), $ability);
            $this->assertFalse(Gate::forUser($candidate)->allows($ability), $ability);
            $this->assertFalse(Gate::forUser($employer)->allows($ability), $ability);
        }

        $this->assertTrue(Gate::forUser($analyst)->allows('admin.overview'));
        $this->assertFalse(Gate::forUser($analyst)->allows('admin.users'));
        $this->assertFalse(Gate::forUser($analyst)->allows('admin.pii'));

        $this->assertTrue(Gate::forUser($candidate)->allows('applications.own'));
        $this->assertFalse(Gate::forUser($candidate)->allows('jobs.manage'));
        $this->assertTrue(Gate::forUser($employer)->allows('jobs.manage'));
        $this->assertFalse(Gate::forUser($employer)->allows('applications.own'));
        $this->assertTrue(Gate::forUser($candidate)->allows('messages.own'));
        $this->assertTrue(Gate::forUser($employer)->allows('messages.own'));
        $this->assertFalse(Gate::forUser($owner)->allows('messages.own'));
        $this->assertFalse(Gate::allows('admin.overview'), 'a guest holds no ability');
    }
}
