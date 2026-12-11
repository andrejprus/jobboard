<?php

namespace Tests\Feature\Cabinets\Employer;

use App\Enums\CompanyTeams\TeamMemberRole;
use App\Models\Applications\Application;
use App\Models\AtsPipeline\RecruitmentStageTransition;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Jobs\JobListing;
use App\Models\Notifications\CabinetNotification;
use App\Models\Notifications\RecruitmentNotificationRead;
use App\Models\TalentPools\RecruitmentTalentEntry;
use App\Models\Tasks\RecruitmentTask;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

class CompanyOperationsTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/employer';

    public function test_tasks_keep_dated_open_items_first_and_stable_order_within_a_date(): void
    {
        $owner = $this->employer();
        $foreign = $this->employer();
        $task = fn (array $fields) => RecruitmentTask::query()->create($fields + [
            'company_id' => $owner->company->id, 'title' => 'Follow up', 'priority' => 'normal', 'status' => 'open',
        ])->getKey();
        $sameDate = now()->startOfDay();
        $older = $task(['due_at' => $sameDate]);
        $undated = $task([]);
        $completed = $task(['status' => 'done', 'due_at' => $sameDate->copy()->subDay()]);
        $newer = $task(['due_at' => $sameDate]);
        $completedUndated = $task(['status' => 'done']);
        $task(['company_id' => $foreign->company->id, 'due_at' => $sameDate]);

        Sanctum::actingAs($owner);
        $path = self::API.'/tasks';
        $items = $this->getJson($path)->assertOk()->json('data');
        self::assertSame([$newer, $older, $undated, $completed, $completedUndated], array_column($items, 'id'));
        $items = $this->getJson($path.'?status=done')->assertOk()->json('data');
        self::assertSame([$completed, $completedUndated], array_column($items, 'id'));
    }

    public function test_tasks_and_assessments_use_only_authorized_jobs_and_company_templates(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        $candidate = $this->seeker();
        $job = JobListing::factory()->for($owner->company)->create();
        $application = Application::factory()->for($job, 'job')->for($candidate)->create();
        $foreign = Application::factory()->for(JobListing::factory()->for($other->company), 'job')->create();

        Sanctum::actingAs($owner);
        $this->postJson(self::API.'/tasks', [
            'title' => 'Follow up', 'application_id' => $foreign->id,
        ])->assertUnprocessable();
        $task = $this->postJson(self::API.'/tasks', [
            'title' => 'Follow up', 'application_id' => $application->id, 'assigned_to' => $owner->id,
        ])->assertCreated()->assertJsonPath('data.job_id', $job->id)->json('data.id');
        $this->patchJson(self::API.'/tasks/'.$task, ['status' => 'done'])->assertOk()->assertJsonPath('data.status', 'done');

        $template = $this->postJson(self::API.'/scorecards/templates', [
            'name' => 'Engineering interview', 'criteria' => ['Systems reasoning', 'Communication'],
        ])->assertCreated()->json('data.id');
        $this->putJson(self::API.'/applications/'.$application->id.'/scorecards', [
            'template_id' => $template, 'ratings' => [['criterion' => 'Systems reasoning', 'score' => 4]],
        ])->assertUnprocessable();
        $this->putJson(self::API.'/applications/'.$application->id.'/scorecards', [
            'template_id' => $template, 'ratings' => [
                ['criterion' => 'Systems reasoning', 'score' => 4, 'comment' => 'Private feedback'],
                ['criterion' => 'Communication', 'score' => 3],
            ],
        ])->assertOk()->assertJsonPath('data.0.ratings.0.comment', 'Private feedback');

        Sanctum::actingAs($other);
        $this->getJson(self::API.'/tasks')->assertOk()->assertJsonCount(0, 'data');
        $this->patchJson(self::API.'/tasks/'.$task, ['status' => 'open'])->assertNotFound();
        $this->getJson(self::API.'/applications/'.$application->id.'/scorecards')->assertNotFound();

        Sanctum::actingAs($candidate);
        $this->getJson('/api/v1/candidate/applications')->assertOk()->assertDontSee('Private feedback');
    }

    public function test_talent_pool_enforces_visibility_and_retention_on_every_read(): void
    {
        $owner = $this->employer();
        $candidate = $this->seeker();
        $job = JobListing::factory()->for($owner->company)->create();
        $application = Application::factory()->for($job, 'job')->for($candidate)->create();

        Sanctum::actingAs($owner);
        $list = $this->postJson(self::API.'/talent-pool', ['name' => 'Backend developers'])->assertCreated()->json('data.id');
        $path = self::API.'/talent-pool/'.$list;
        $retainUntil = now()->addDays(30)->toDateString();
        $this->putJson($path.'/applications/'.$application->id, [
            'retain_until' => $retainUntil, 'tags' => ['Laravel'],
        ])->assertOk()->assertJsonPath('data.tags.0', 'Laravel');
        $this->getJson($path)->assertOk()->assertJsonCount(1, 'data');

        $candidate->settings()->create(['data' => ['hidden_company_ids' => [$owner->company->id]]]);
        $this->getJson($path)->assertOk()->assertJsonCount(0, 'data');
        $this->putJson($path.'/applications/'.$application->id, ['retain_until' => $retainUntil])->assertUnprocessable();

        $candidate->settings()->update(['data' => json_encode([])]);
        $this->travel(31)->days();
        $this->getJson($path)->assertOk()->assertJsonCount(0, 'data');

        $entry = ['list_id' => $list, 'application_id' => $application->id];
        $this->assertDatabaseHas(RecruitmentTalentEntry::class, $entry);

        $this->artisan('schedule:test', ['--name' => 'prune-expired-talent-entries'])->assertSuccessful();

        $this->assertDatabaseMissing(RecruitmentTalentEntry::class, $entry);
        $this->assertModelExists($application);
    }

    public function test_reports_count_real_company_data_and_export_only_selected_columns(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create([
            'title' => 'Engineering opening', 'views_count' => 8, 'published_at' => now()->subDays(10),
        ]);
        $application = Application::factory()->for($job, 'job')->create(['created_at' => now()->subDays(5)]);
        Application::factory()->for(JobListing::factory()->for($other->company), 'job')->create();

        Sanctum::actingAs($owner);
        $this->patchJson(self::API.'/applications/'.$application->id.'/stage', ['stage_key' => 'offer'])->assertOk();
        $this->patchJson(self::API.'/applications/'.$application->id.'/stage', ['stage_key' => 'offer-accepted'])->assertOk();
        $this->patchJson(self::API.'/applications/'.$application->id.'/stage', ['stage_key' => 'hired'])->assertOk();
        $this->getJson(self::API.'/analytics')->assertOk()
            ->assertJsonPath('data.metrics.applications', 1)
            ->assertJsonPath('data.metrics.application_conversion_rate', 12.5)
            ->assertJsonPath('data.metrics.offers', 1)
            ->assertJsonPath('data.metrics.offer_acceptance_rate', 100)
            ->assertJsonPath('data.metrics.time_to_hire_days', 5)
            ->assertJsonPath('data.metrics.time_to_fill_days', 10)
            ->assertJsonPath('data.jobs.0', ['label' => $job->title, 'applications' => 1, 'hires' => 1, 'rejections' => 0]);

        $query = self::API.'/reports?group=job&metrics[]=applications&format=';
        $this->getJson($query.'json')->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['data' => [['label' => $job->title, 'applications' => 1]], 'group' => 'job']);
        $csv = $this->get($query.'csv')->assertDownload('recruitment-report.csv')
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Content-Type-Options', 'nosniff')->streamedContent();
        self::assertStringContainsString("Group,Applications\n\"Engineering opening\",1\n", $csv);
        $pdf = $this->get($query.'pdf')->assertDownload('recruitment-report.pdf')
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Content-Type-Options', 'nosniff')->getContent();
        self::assertStringStartsWith('%PDF-1.4', $pdf);
        self::assertStringContainsString('Engineering opening', $pdf);
        $xlsx = $this->get($query.'xlsx')->assertDownload('recruitment-report.xlsx')
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Content-Type-Options', 'nosniff')->streamedContent();
        $path = tempnam(sys_get_temp_dir(), 'employer-test-report-');
        try {
            file_put_contents($path, $xlsx);
            $zip = new ZipArchive;
            self::assertTrue($zip->open($path));
            $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
            self::assertNotFalse(simplexml_load_string($xml));
            self::assertStringContainsString('Engineering opening', $xml);
            self::assertStringNotContainsString('Hires', $xml);
            $zip->close();
        } finally {
            unlink($path);
        }
    }

    public function test_report_permission_follows_membership_role_and_selected_company(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        $member = $this->employerWithoutCompany();
        $membership = CompanyMember::factory()->for($owner->company)->for($member)->create(['role' => TeamMemberRole::HrManager]);
        CompanyMember::factory()->for($other->company)->for($member)->create(['role' => TeamMemberRole::Viewer]);
        $scope = self::API.'/reports?format=csv&company_id=';

        Sanctum::actingAs($member);
        $this->get($scope.$owner->company->id)->assertDownload('recruitment-report.csv');
        $this->getJson($scope.$other->company->id)->assertForbidden();

        $membership->update(['role' => TeamMemberRole::Viewer]);
        $this->getJson($scope.$owner->company->id)->assertForbidden();
    }

    public function test_hiring_updates_are_company_scoped_and_read_markers_belong_to_the_viewer(): void
    {
        $employer = $this->employer();
        $other = $this->employer();
        $candidate = $this->seeker();
        $application = Application::factory()->for(JobListing::factory()->for($employer->company), 'job')->for($candidate)->create();
        $notification = 'application-'.$application->id;
        $url = self::API.'/notifications';

        Sanctum::actingAs($other);
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data');
        $this->patchJson($url.'/'.$notification.'/read')->assertNotFound();

        Sanctum::actingAs($employer);
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.id', $notification)
            ->assertJsonPath('data.0.actor', $candidate->name)
            ->assertJsonPath('meta.unread', 1);
        $this->patchJson($url.'/'.$notification.'/read')->assertOk();
        $this->getJson($url)->assertOk()->assertJsonPath('meta.unread', 0);
        $this->assertDatabaseHas(RecruitmentNotificationRead::class, [
            'user_id' => $employer->id, 'company_id' => $employer->company->id, 'notification_key' => $notification,
        ]);
    }

    public function test_unread_hiring_updates_keep_legacy_pagination_and_exclude_read_entries(): void
    {
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        $first = Application::factory()->for($job, 'job')->create();
        $second = Application::factory()->for($job, 'job')->create();
        $url = self::API.'/notifications';

        Sanctum::actingAs($owner);
        $this->patchJson($url.'/application-'.$first->id.'/read')->assertOk();
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.unread', 1);
        $this->getJson($url.'?page=1&unread=1')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', 'application-'.$second->id)->assertJsonPath('meta.unread', 1);
        $this->getJson($url.'?pagination=cursor&limit=1&unread=1')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', 'application-'.$second->id)->assertJsonPath('meta.next_cursor', null);
        $this->getJson($url.'?unread=0')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson($url.'?unread[]=1')->assertUnprocessable()->assertJsonValidationErrors('unread');
    }

    public function test_marking_hiring_updates_read_is_safe_across_member_roles_and_companies(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        $recruiter = $this->employerWithoutCompany();
        $viewer = $this->employerWithoutCompany();
        $company = $owner->company;
        $assigned = JobListing::factory()->for($company)->create();
        $unassigned = JobListing::factory()->for($company)->create();
        $thirdCompanyJob = JobListing::factory()->for($other->company)->create();
        $membership = CompanyMember::factory()->for($company)->for($recruiter)->create(['role' => TeamMemberRole::Recruiter]);
        $membership->jobs()->attach($assigned);
        $viewerMembership = CompanyMember::factory()->for($company)->for($viewer)->create(['role' => TeamMemberRole::Viewer]);
        $viewerMembership->jobs()->attach($assigned);
        $otherMembership = CompanyMember::factory()->for($other->company)->for($recruiter)->create(['role' => TeamMemberRole::Recruiter]);
        $otherMembership->jobs()->attach($thirdCompanyJob);

        $read = Application::factory()->for($assigned, 'job')->create();
        $unread = Application::factory()->count(2)->for($assigned, 'job')->create();
        $restricted = Application::factory()->for($unassigned, 'job')->create();
        $foreign = Application::factory()->for($thirdCompanyJob, 'job')->create();
        $personal = CabinetNotification::query()->insertGetId([
            'user_id' => $recruiter->id, 'title' => 'Personal notice', 'message' => 'Review your account.', 'created_at' => now(),
        ]);
        $companyNotice = CabinetNotification::query()->insertGetId([
            'user_id' => $recruiter->id, 'company_id' => $company->id, 'title' => 'Company notice', 'message' => 'Review this workspace.', 'created_at' => now(),
        ]);
        $otherNotice = CabinetNotification::query()->insertGetId([
            'user_id' => $recruiter->id, 'company_id' => $other->company->id, 'title' => 'Other company notice', 'message' => 'Review that workspace.', 'created_at' => now(),
        ]);
        $private = CabinetNotification::query()->insertGetId([
            'user_id' => $viewer->id, 'title' => 'Private notice', 'message' => 'Review your account.', 'created_at' => now(),
        ]);
        $url = self::API.'/notifications';
        $scope = '?company_id='.$company->id;

        $this->patchJson($url.'/read-all'.$scope)->assertUnauthorized();
        Sanctum::actingAs($viewer);
        $this->getJson($url.$scope)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', 'notice-'.$private);

        Sanctum::actingAs($recruiter);
        $this->patchJson($url.'/application-'.$read->id.'/read'.$scope)->assertOk();
        $marker = ['user_id' => $recruiter->id, 'company_id' => $company->id];
        $readAt = RecruitmentNotificationRead::query()->where($marker + ['notification_key' => 'application-'.$read->id])->first(['read_at'])?->getRawOriginal('read_at');
        $this->getJson($url.$scope.'&pagination=cursor&limit=1&unread=1')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.unread', 4);

        $this->travel(1)->minutes();
        DB::enableQueryLog();
        try {
            $this->patchJson($url.'/read-all'.$scope)->assertOk()->assertExactJson(['data' => ['read' => true]]);
            $writes = collect(DB::getQueryLog())->pluck('query')->filter(
                static fn (string $sql): bool => str_starts_with($sql, 'insert or ignore into "recruitment_notification_reads"')
                    || str_starts_with($sql, 'update "cabinet_notifications"'),
            );
            self::assertCount(2, $writes);
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $this->patchJson($url.'/read-all'.$scope)->assertOk();
        $this->getJson($url.$scope.'&unread=1')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.unread', 0);
        $this->getJson($url.'?company_id='.$other->company->id.'&unread=1')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonFragment(['id' => 'application-'.$foreign->id])->assertJsonFragment(['id' => 'notice-'.$otherNotice]);
        foreach ($unread as $entry) {
            $this->assertDatabaseHas(RecruitmentNotificationRead::class, $marker + ['notification_key' => 'application-'.$entry->id]);
        }
        $this->assertDatabaseHas(RecruitmentNotificationRead::class, $marker + ['notification_key' => 'application-'.$read->id, 'read_at' => $readAt]);
        $this->assertDatabaseMissing(RecruitmentNotificationRead::class, ['notification_key' => 'application-'.$restricted->id]);
        $this->assertDatabaseMissing(RecruitmentNotificationRead::class, ['notification_key' => 'application-'.$foreign->id]);
        $this->assertDatabaseMissing(CabinetNotification::class, ['id' => $personal, 'read_at' => null]);
        $this->assertDatabaseMissing(CabinetNotification::class, ['id' => $companyNotice, 'read_at' => null]);
        $this->assertDatabaseHas(CabinetNotification::class, ['id' => $otherNotice, 'read_at' => null]);
        $this->assertDatabaseHas(CabinetNotification::class, ['id' => $private, 'read_at' => null]);

        $membership->update(['active' => false]);
        $this->patchJson($url.'/read-all'.$scope)->assertForbidden();
        $this->getJson($url.$scope.'&unread=1')->assertForbidden();
    }

    #[DataProvider('notificationRoles')]
    public function test_team_roles_mark_only_their_visible_applications_read(TeamMemberRole $role, int $visible): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        $company = $owner->company;
        $assigned = JobListing::factory()->for($company)->create();
        $unassigned = JobListing::factory()->for($company)->create();
        $first = Application::factory()->for($assigned, 'job')->create();
        $second = Application::factory()->for($unassigned, 'job')->create();
        $member = $role === TeamMemberRole::CompanyOwner ? $owner : $this->employerWithoutCompany();
        if ($role !== TeamMemberRole::CompanyOwner) {
            CompanyMember::factory()->for($company)->for($member)->create(['role' => $role])->jobs()->attach($assigned);
        }

        Sanctum::actingAs($member);
        $url = self::API.'/notifications';
        $scope = '?company_id='.$company->id;
        $list = $this->getJson($url.$scope.'&unread=1')->assertOk()->assertJsonCount($visible, 'data')
            ->assertJsonPath('meta.unread', $visible)->json('data');
        $expected = array_slice(['application-'.$first->id, 'application-'.$second->id], 0, $visible);
        self::assertEqualsCanonicalizing($expected, array_column($list, 'id'));
        $this->patchJson($url.'/read-all?company_id='.$other->company->id)->assertForbidden();
        $this->patchJson($url.'/read-all'.$scope)->assertOk();
        $this->getJson($url.$scope.'&unread=1')->assertOk()->assertJsonPath('meta.unread', 0);
        $markers = RecruitmentNotificationRead::query()->where('user_id', $member->id)->pluck('notification_key');
        self::assertEqualsCanonicalizing($expected, $markers->all());
    }

    public static function notificationRoles(): array
    {
        return [
            'owner' => [TeamMemberRole::CompanyOwner, 2],
            'company administrator' => [TeamMemberRole::CompanyAdministrator, 2],
            'HR manager' => [TeamMemberRole::HrManager, 2],
            'recruiter' => [TeamMemberRole::Recruiter, 1],
            'hiring manager' => [TeamMemberRole::HiringManager, 1],
            'interviewer' => [TeamMemberRole::Interviewer, 1],
            'viewer' => [TeamMemberRole::Viewer, 0],
        ];
    }

    public function test_opening_an_application_records_one_public_view_event(): void
    {
        $owner = $this->employer();
        $candidate = $this->seeker();
        $application = Application::factory()->for(JobListing::factory()->for($owner->company), 'job')->for($candidate)->create();
        Sanctum::actingAs($owner);
        $this->patchJson(self::API.'/applications/'.$application->id.'/viewed')->assertOk();
        $this->patchJson(self::API.'/applications/'.$application->id.'/viewed')->assertOk();
        self::assertSame(1, RecruitmentStageTransition::query()->where([
            'application_id' => $application->id, 'public_status' => 'viewed',
        ])->count());

        Sanctum::actingAs($candidate);
        $this->getJson('/api/v1/candidate/applications')->assertOk()
            ->assertJsonPath('data.0.status', 'viewed')
            ->assertJsonMissingPath('data.0.history.1.actor_id');
    }
}
