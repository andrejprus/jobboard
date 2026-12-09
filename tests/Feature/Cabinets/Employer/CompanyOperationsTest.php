<?php

namespace Tests\Feature\Cabinets\Employer;

use App\Models\Applications\Application;
use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use ZipArchive;

class CompanyOperationsTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/employer';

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
        $this->assertDatabaseHas('recruitment_talent_entries', $entry);

        $this->artisan('schedule:test', ['--name' => 'prune-expired-talent-entries'])->assertSuccessful();

        $this->assertDatabaseMissing('recruitment_talent_entries', $entry);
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
        $this->getJson($query.'json')->assertExactJson(['data' => [['label' => $job->title, 'applications' => 1]], 'group' => 'job']);
        $csv = $this->get($query.'csv')->assertDownload('recruitment-report.csv')->streamedContent();
        self::assertStringContainsString("Group,Applications\n\"Engineering opening\",1\n", $csv);
        $pdf = $this->get($query.'pdf')->assertDownload('recruitment-report.pdf')->getContent();
        self::assertStringStartsWith('%PDF-1.4', $pdf);
        self::assertStringContainsString('Engineering opening', $pdf);
        $xlsx = $this->get($query.'xlsx')->assertDownload('recruitment-report.xlsx')->streamedContent();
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
        $this->assertDatabaseHas('recruitment_notification_reads', [
            'user_id' => $employer->id, 'company_id' => $employer->company->id, 'notification_key' => $notification,
        ]);
    }

    public function test_opening_an_application_records_one_public_view_event(): void
    {
        $owner = $this->employer();
        $candidate = $this->seeker();
        $application = Application::factory()->for(JobListing::factory()->for($owner->company), 'job')->for($candidate)->create();
        Sanctum::actingAs($owner);
        $this->patchJson(self::API.'/applications/'.$application->id.'/viewed')->assertOk();
        $this->patchJson(self::API.'/applications/'.$application->id.'/viewed')->assertOk();
        self::assertSame(1, DB::table('recruitment_stage_transitions')->where([
            'application_id' => $application->id, 'public_status' => 'viewed',
        ])->count());

        Sanctum::actingAs($candidate);
        $this->getJson('/api/v1/candidate/applications')->assertOk()
            ->assertJsonPath('data.0.status', 'viewed')
            ->assertJsonMissingPath('data.0.history.1.actor_id');
    }
}
