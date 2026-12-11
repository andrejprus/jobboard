<?php

namespace Tests\Feature\Cabinets;

use App\Models\Settings\PlatformSetting;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserPayloadTest extends TestCase
{
    use RefreshDatabase;

    private const INTERNAL = ['password', 'remember_token', 'is_admin', 'blocked_at', 'blocked_reason', 'last_login_at', 'two_factor_secret'];

    public function test_api_user_reports_the_cabinet_and_abilities_of_every_role(): void
    {
        $candidate = $this->seeker();
        $employer = $this->employer();
        $cases = [
            [$candidate, 'candidate', 'seeker', config('cabinets.candidate.abilities')],
            [$employer, 'employer', 'employer', config('cabinets.employer.abilities')],
            [$this->admin(), 'admin', 'admin', config('cabinets.admin.levels.owner')],
            [$this->admin('moderator'), 'admin', 'admin', config('cabinets.admin.levels.moderator')],
            [$this->admin('technical'), 'admin', 'admin', config('cabinets.admin.levels.technical')],
            [$this->admin('analyst'), 'admin', 'admin', config('cabinets.admin.levels.analyst')],
        ];

        foreach ($cases as [$user, $cabinet, $role, $abilities]) {
            Sanctum::actingAs($user);

            $response = $this->getJson('/api/user')
                ->assertOk()
                ->assertJsonPath('id', $user->id)
                ->assertJsonPath('email', $user->email)
                ->assertJsonPath('name', $user->name)
                ->assertJsonPath('cabinet', $cabinet)
                ->assertJsonPath('role', $role)
                ->assertJsonPath('admin_level', $user->admin_level?->value)
                ->assertJsonPath('abilities', $abilities)
                ->assertJsonStructure(['id', 'name', 'email', 'role', 'cabinet', 'admin_level', 'abilities', 'company', 'skills']);

            foreach (self::INTERNAL as $key) {
                $response->assertJsonMissingPath($key);
            }
        }
    }

    public function test_existing_fields_survive_next_to_the_new_ones(): void
    {
        $employer = $this->employer();
        $employer->skills()->attach(Skill::factory()->create(['name' => 'Hiring']));
        $employer->setAttribute('internal_marker', 'fixture');
        Sanctum::actingAs($employer);

        $this->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('company.id', $employer->company->id)
            ->assertJsonPath('skills.0.name', 'Hiring')
            ->assertJsonMissingPath('internal_marker')
            ->assertJsonStructure(['id', 'name', 'email', 'email_verified_at', 'role', 'created_at', 'updated_at', 'company', 'skills', 'cabinet', 'abilities']);
    }

    public function test_login_and_register_return_the_same_payload(): void
    {
        $this->employer(['email' => 'boss@example.com', 'password' => 'password']);

        $this->postJson('/api/login', ['email' => 'boss@example.com', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('user.cabinet', 'employer')
            ->assertJsonPath('user.role', 'employer')
            ->assertJsonPath('user.abilities', config('cabinets.employer.abilities'))
            ->assertJsonPath('user.admin_level', null)
            ->assertJsonMissingPath('user.is_admin')
            ->assertJsonMissingPath('user.password');

        $this->admin('moderator', ['email' => 'mod@example.com', 'password' => 'password']);
        $this->postJson('/api/login', ['email' => 'mod@example.com', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('user.cabinet', 'admin')
            ->assertJsonPath('user.role', 'admin')
            ->assertJsonPath('user.admin_level', 'moderator')
            ->assertJsonPath('user.abilities', config('cabinets.admin.levels.moderator'))
            ->assertJsonPath('user.company', null);

        $this->postJson('/api/register', [
            'name' => 'Jane Example', 'email' => 'jane@example.com', 'password' => 'secret-password',
            'password_confirmation' => 'secret-password', 'role' => 'employer',
            'preferred_locale' => 'en', 'country_code' => 'lt', 'terms_accepted' => true,
            'company_name' => 'Jane Company', 'company_country_code' => 'lt',
            'registration_number' => 'LT-1001', 'phone' => '+37060000000',
        ])
            ->assertCreated()
            ->assertJsonPath('user.cabinet', 'employer')
            ->assertJsonPath('user.abilities', config('cabinets.employer.abilities'));
    }

    public function test_registration_can_be_closed_by_the_platform_setting(): void
    {
        PlatformSetting::set('registration_enabled', false);
        $registration = [
            'name' => 'Jane Example', 'email' => 'jane@example.com', 'password' => 'secret-password',
            'password_confirmation' => 'secret-password', 'role' => 'seeker',
            'preferred_locale' => 'en', 'country_code' => 'lt', 'terms_accepted' => true,
        ];

        $this->postJson('/api/register', $registration)
            ->assertForbidden()
            ->assertExactJson(['message' => 'Registration is currently closed.']);
        $this->assertDatabaseCount(User::class, 0);

        PlatformSetting::set('registration_enabled', true);
        $this->postJson('/api/register', $registration)->assertCreated();
    }
}
