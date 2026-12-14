<?php

namespace Tests\Feature\IndividualActions\Leaf112;

use App\Actions\CandidateProfiles\CreateCandidateProfile;
use App\Actions\CandidateProfiles\UpdateCareerProfile;
use App\Actions\Companies\CreateCompany;
use App\Actions\Identity\RegisterUser;
use App\Data\Companies\CompanyData;
use App\Data\Identity\RegistrationData;
use App\Enums\Identity\Cabinet;
use App\Models\CandidateProfiles\Profile;
use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Notifications\RecruitmentActivity;
use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class ProfileAndTeamActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_creation_is_idempotent_and_preserves_existing_career_data(): void
    {
        $candidate = $this->seeker(['first_name' => 'Asta', 'last_name' => 'Jonaitė', 'preferred_locale' => 'lt', 'country_code' => 'LT']);
        $region = $this->geographicRegion('LT', 'VL', 'Vilnius');
        $city = $this->geographicCity($region, 'Vilnius');
        $create = app(CreateCandidateProfile::class);

        $profile = $create($candidate, $region->id, $city->id);
        $this->assertSame('lt', $profile->data['locale']);
        $this->assertSame('Vilnius', $profile->data['city']);
        $profile->update(['data' => [...$profile->data, 'headline' => 'Software engineer']]);

        $retried = $create($candidate, $region->id, $city->id);
        $this->assertTrue($profile->is($retried));
        $this->assertSame('Software engineer', $retried->data['headline']);
        $this->assertDatabaseCount(Profile::class, 1);
    }

    public function test_stale_candidate_cannot_recreate_a_profile_after_deactivation(): void
    {
        $candidate = $this->seeker(['country_code' => 'LT']);
        $candidate->fresh()->forceFill(['blocked_at' => now()])->save();

        foreach ([
            fn () => app(CreateCandidateProfile::class)($candidate),
            fn () => app(UpdateCareerProfile::class)($candidate, ['headline' => 'New headline']),
        ] as $write) {
            try {
                $write();
                $this->fail('A deactivated account must not recreate its profile.');
            } catch (HttpExceptionInterface $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }

        $this->assertDatabaseCount(Profile::class, 0);
    }

    public function test_company_creation_rechecks_a_stale_user_inside_the_action(): void
    {
        $actor = $this->employerWithoutCompany()->load('company');
        $create = app(CreateCompany::class);
        $this->assertSame('First Company', $create($actor, new CompanyData('First Company'))->name);
        $this->assertSame('Second Company', $create($actor, new CompanyData('Second Company'))->name);
        $this->assertSame(['First Company', 'Second Company'], $actor->ownedCompanies()->orderBy('id')->pluck('name')->all());

        $actor->fresh()->forceFill(['blocked_at' => now()])->save();
        try {
            $create($actor, new CompanyData('Unauthorized Company'));
            $this->fail('A stale user instance must not create a company after the account is blocked.');
        } catch (HttpExceptionInterface $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }

        $this->assertDatabaseCount(Company::class, 2);
        $this->assertDatabaseMissing(Company::class, ['name' => 'Unauthorized Company']);
    }

    public function test_registration_in_a_rolled_back_transaction_does_not_send_verification(): void
    {
        Notification::fake();
        $data = RegistrationData::fromValidated([
            'first_name' => 'Asta', 'last_name' => 'Jonaitė', 'email' => 'asta@example.test',
            'password' => 'valid-password-123', 'preferred_locale' => 'lt', 'country_code' => 'LT',
        ], Cabinet::Candidate, requiresTermsVersion: false);

        try {
            DB::transaction(function () use ($data) {
                app(RegisterUser::class)($data, '127.0.0.1');
                throw new RuntimeException('Roll back registration');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('Roll back registration', $exception->getMessage());
        }

        $this->assertDatabaseCount(User::class, 0);
        $this->assertDatabaseCount(Profile::class, 0);
        Notification::assertNothingSent();
    }

    public function test_role_changes_are_idempotent_and_keep_other_team_details(): void
    {
        $owner = $this->employer();
        $recruiter = $this->employerWithoutCompany();
        Sanctum::actingAs($owner);

        $base = '/api/v1/employer/team';
        $invite = ['email' => $recruiter->email, 'role' => 'recruiter', 'position' => 'Hiring partner'];
        $token = $this->postJson($base, $invite)->assertCreated()->json('data.token');
        $this->postJson($base, $invite)->assertConflict();
        Sanctum::actingAs($recruiter);
        $member = $this->postJson($base.'/invitations/accept', ['token' => $token])->assertCreated()->json('data.id');
        Sanctum::actingAs($owner);

        $url = $base.'/'.$member;
        $this->patchJson($url, ['role' => 'viewer'])->assertOk()
            ->assertJsonPath('data.role', 'viewer')->assertJsonPath('data.position', 'Hiring partner');
        $this->patchJson($url, ['role' => 'viewer'])->assertOk();
        $this->assertDatabaseCount(CompanyMember::class, 1);
        $this->assertDatabaseCount(RecruitmentActivity::class, 3);

        $this->patchJson($url, ['position' => 'Compliance reviewer'])->assertOk()
            ->assertJsonPath('data.role', 'viewer')->assertJsonPath('data.position', 'Compliance reviewer');
        $this->assertDatabaseCount(RecruitmentActivity::class, 4);
    }
}
