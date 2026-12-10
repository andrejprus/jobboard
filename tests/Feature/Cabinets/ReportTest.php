<?php

namespace Tests\Feature\Cabinets;

use App\Enums\Moderation\ReportReason;
use App\Enums\Moderation\ReportStatus;
use App\Enums\Moderation\ReportTarget;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Moderation\Report;
use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_factory_makes_an_open_report_about_a_job(): void
    {
        $report = Report::factory()->create()->fresh();

        $this->assertSame(ReportStatus::Open, $report->status);
        $this->assertInstanceOf(ReportReason::class, $report->reason);
        $this->assertSame((new JobListing)->getMorphClass(), $report->reportable_type);
        $this->assertInstanceOf(JobListing::class, $report->reportable);
        $this->assertInstanceOf(User::class, $report->reporter);
        $this->assertNull($report->resolver);
        $this->assertNull($report->resolved_at);
        $this->assertSame('open', $report->toArray()['status']);
    }

    public function test_a_report_can_be_about_a_job_a_company_or_a_user(): void
    {
        $targets = [
            [ReportTarget::Job, JobListing::factory()->create()],
            [ReportTarget::Company, Company::factory()->create()],
            [ReportTarget::User, $this->seeker()],
        ];

        foreach ($targets as [$target, $model]) {
            $report = Report::factory()->create(['reportable_type' => $model->getMorphClass(), 'reportable_id' => $model->getKey(), 'reason' => ReportReason::Scam]);

            $this->assertTrue($report->fresh()->reportable->is($model), $target->value);
        }

        $this->assertSame(3, Report::with('reportable')->get()->filter(fn (Report $r) => $r->reportable !== null)->count());
    }

    public function test_resolution_fields_are_not_mass_assignable_and_the_open_scope_filters(): void
    {
        $reporter = $this->seeker();
        $job = JobListing::factory()->create();
        $admin = $this->admin();

        $report = Report::create([
            'reporter_id' => $reporter->id, 'reportable_type' => (new JobListing)->getMorphClass(), 'reportable_id' => $job->id,
            'reason' => 'spam', 'details' => 'Looks fake',
            'status' => 'resolved', 'resolved_by' => $admin->id, 'resolved_at' => now(), 'resolution_note' => 'self-approved',
        ])->fresh();

        $this->assertSame(ReportStatus::Open, $report->status);
        $this->assertNull($report->resolved_by);
        $this->assertNull($report->resolution_note);
        $this->assertSame(ReportReason::Spam, $report->reason);

        $resolved = Report::factory()->resolved($admin)->create();
        $this->assertSame(ReportStatus::Resolved, $resolved->status);
        $this->assertTrue($resolved->resolver->is($admin));
        $this->assertNotNull($resolved->resolved_at);
        $this->assertSame([$report->id], Report::open()->pluck('id')->all());
    }

    public function test_every_reason_and_status_value_is_storable(): void
    {
        foreach (ReportReason::cases() as $reason) {
            foreach ([ReportStatus::Open, ReportStatus::Resolved, ReportStatus::Dismissed] as $status) {
                $this->assertSame($reason, Report::factory()->create(['reason' => $reason, 'status' => $status])->fresh()->reason);
            }
        }

        $this->assertSame(['spam', 'scam', 'discrimination', 'misleading', 'duplicate', 'inappropriate', 'other'], array_column(ReportReason::cases(), 'value'));
        $this->assertSame(['open', 'resolved', 'dismissed'], array_column(ReportStatus::cases(), 'value'));
    }
}
