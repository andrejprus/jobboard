<?php

namespace Tests\Feature\Cabinets\Employer;

use App\Enums\CompanyTeams\TeamMemberRole;
use App\Models\Applications\Application;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Jobs\JobListing;
use App\Models\Recruitment\RecruitmentScorecard;
use App\Models\Recruitment\RecruitmentScorecardTemplate;
use App\Models\TalentPools\RecruitmentTalentEntry;
use App\Models\TalentPools\RecruitmentTalentList;
use App\Models\Tasks\RecruitmentTask;
use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Talent pools, tasks, scorecards and analytics stay inside the selected company.
 * Each refusal is paired with the same operation succeeding for the company that owns the record.
 */
final class AtsCompanyIsolationTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/employer';

    public function test_another_company_cannot_read_or_change_talent_pools(): void
    {
        $alpha = $this->workspace('Alpha Platform Engineer');
        $beta = $this->workspace('Beta Data Analyst');
        $before = $this->records($alpha);
        $change = ['retain_until' => now()->addDays(60)->toDateString(), 'tags' => ['Intruder']];
        $entry = self::API."/talent-pool/{$alpha['list']}/applications/{$alpha['application']->id}";

        Sanctum::actingAs($beta['owner']);
        $this->getJson(self::API.'/talent-pool')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $beta['list']);
        $this->getJson(self::API.'/talent-pool/'.$alpha['list'])->assertNotFound();
        $this->putJson($entry, $change)->assertNotFound();
        $this->putJson(self::API."/talent-pool/{$alpha['list']}/applications/{$beta['application']->id}", $change)->assertNotFound();
        $this->putJson(self::API."/talent-pool/{$beta['list']}/applications/{$alpha['application']->id}", $change)->assertNotFound();
        $this->deleteJson($entry)->assertNotFound();
        // Removing through an own list succeeds as a no-op and must leave the other company's entry in place.
        $this->deleteJson(self::API."/talent-pool/{$beta['list']}/applications/{$alpha['application']->id}")->assertOk();

        $selected = '?company_id='.$alpha['owner']->company->id;
        $this->getJson(self::API.'/talent-pool'.$selected)->assertForbidden();
        $this->getJson(self::API.'/talent-pool/'.$alpha['list'].$selected)->assertForbidden();
        $this->postJson(self::API.'/talent-pool'.$selected, ['name' => 'Intruder'])->assertForbidden();
        $this->putJson($entry.$selected, $change)->assertForbidden();
        $this->deleteJson($entry.$selected)->assertForbidden();
        self::assertSame($before, $this->records($alpha));

        Sanctum::actingAs($alpha['owner']);
        $this->getJson(self::API.'/talent-pool/'.$alpha['list'])->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.application_id', $alpha['application']->id)
            ->assertJsonPath('data.0.tags', ['Alpha tag']);
        $this->putJson($entry, $change)->assertOk()->assertJsonPath('data.tags', ['Intruder']);
        $this->deleteJson($entry)->assertOk();
        $this->getJson(self::API.'/talent-pool/'.$alpha['list'])->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_another_company_cannot_read_change_or_link_tasks(): void
    {
        $alpha = $this->workspace('Alpha Platform Engineer');
        $beta = $this->workspace('Beta Data Analyst');
        $before = $this->records($alpha);

        Sanctum::actingAs($beta['owner']);
        $this->getJson(self::API.'/tasks')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $beta['task'])->assertDontSee('Alpha Platform Engineer');
        $this->getJson(self::API.'/tasks?assigned_to='.$alpha['owner']->id)->assertOk()->assertJsonCount(0, 'data');
        $this->patchJson(self::API.'/tasks/'.$alpha['task'], ['status' => 'done'])->assertNotFound();

        // A task without an application, so that each foreign reference is judged on its own field.
        $plain = $this->postJson(self::API.'/tasks', ['title' => 'Beta planning'])->assertCreated()->json('data.id');
        foreach (['job_id' => $alpha['job']->id, 'application_id' => $alpha['application']->id, 'assigned_to' => $alpha['owner']->id] as $field => $foreign) {
            $this->postJson(self::API.'/tasks', ['title' => 'Intruder', $field => $foreign])
                ->assertUnprocessable()->assertJsonValidationErrors($field);
            $this->patchJson(self::API.'/tasks/'.$plain, [$field => $foreign])
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->patchJson(self::API.'/tasks/'.$beta['task'], ['application_id' => $alpha['application']->id])
            ->assertUnprocessable()->assertJsonValidationErrors('application_id');

        $selected = '?company_id='.$alpha['owner']->company->id;
        $this->getJson(self::API.'/tasks'.$selected)->assertForbidden();
        $this->postJson(self::API.'/tasks'.$selected, ['title' => 'Intruder'])->assertForbidden();
        $this->patchJson(self::API.'/tasks/'.$alpha['task'].$selected, ['status' => 'done'])->assertForbidden();
        self::assertSame($before, $this->records($alpha));
        self::assertSame(2, RecruitmentTask::query()->where('company_id', $beta['owner']->company->id)->count());
        $this->assertDatabaseHas(RecruitmentTask::class, [
            'id' => $plain, 'job_id' => null, 'application_id' => null, 'assigned_to' => null,
        ]);

        Sanctum::actingAs($alpha['owner']);
        $this->getJson(self::API.'/tasks')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $alpha['task']);
        $this->patchJson(self::API.'/tasks/'.$alpha['task'], ['status' => 'done'])->assertOk()->assertJsonPath('data.status', 'done');
    }

    public function test_another_company_cannot_read_write_or_compare_scorecards(): void
    {
        $alpha = $this->workspace('Alpha Platform Engineer');
        $beta = $this->workspace('Beta Data Analyst');
        $alphaSecond = $this->applicant($alpha['job']);
        $betaSecond = $this->applicant($beta['job']);
        $before = $this->records($alpha);
        $path = static fn (Application $application): string => self::API.'/applications/'.$application->id.'/scorecards';
        $ratings = fn (int $template): array => ['template_id' => $template, 'ratings' => [['criterion' => 'Judgement', 'score' => 1]]];

        Sanctum::actingAs($beta['owner']);
        $this->putJson($path($betaSecond), $ratings($beta['template']))->assertOk();
        $this->getJson(self::API.'/scorecards/templates')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $beta['template']);
        $this->getJson($path($alpha['application']))->assertNotFound();
        $this->putJson($path($alpha['application']), $ratings($beta['template']))->assertNotFound();
        $this->putJson($path($alpha['application']), $ratings($alpha['template']))->assertNotFound();
        $this->putJson($path($beta['application']), $ratings($alpha['template']))->assertNotFound();
        $this->getJson($this->comparison($alpha['template'], [$beta['application']->id, $betaSecond->id]))->assertNotFound();
        $this->getJson($this->comparison($beta['template'], [$beta['application']->id, $alpha['application']->id]))->assertNotFound();
        $this->getJson($this->comparison($beta['template'], [$alpha['application']->id, $alphaSecond->id]))->assertNotFound();

        $selected = '?company_id='.$alpha['owner']->company->id;
        $this->getJson(self::API.'/scorecards/templates'.$selected)->assertForbidden();
        $this->postJson(self::API.'/scorecards/templates'.$selected, ['name' => 'Intruder', 'criteria' => ['Judgement']])->assertForbidden();
        $this->getJson($path($alpha['application']).$selected)->assertForbidden();
        $this->putJson($path($alpha['application']).$selected, $ratings($alpha['template']))->assertForbidden();
        $this->getJson($this->comparison($alpha['template'], [$alpha['application']->id, $alphaSecond->id], $alpha['owner']->company->id))->assertForbidden();
        self::assertSame($before, $this->records($alpha));

        $own = $this->getJson($this->comparison($beta['template'], [$beta['application']->id, $betaSecond->id]))->assertOk()->json('data');
        self::assertEqualsCanonicalizing([$beta['application']->id, $betaSecond->id], array_column($own, 'application_id'));

        Sanctum::actingAs($alpha['owner']);
        $this->getJson($path($alpha['application']))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.ratings.0.score', 4);
        $this->putJson($path($alphaSecond), $ratings($alpha['template']))->assertOk();
        $compared = $this->getJson($this->comparison($alpha['template'], [$alpha['application']->id, $alphaSecond->id]))->assertOk()->json('data');
        self::assertEqualsCanonicalizing([$alpha['application']->id, $alphaSecond->id], array_column($compared, 'application_id'));
    }

    public function test_analytics_reports_and_dashboard_count_only_the_selected_company(): void
    {
        $alpha = $this->workspace('Alpha Platform Engineer', views: 8);
        $beta = $this->workspace('Beta Data Analyst', views: 10);
        $hired = $this->applicant($alpha['job']);
        CompanyMember::factory()->for($alpha['owner']->company)->for($this->employerWithoutCompany())
            ->create(['role' => TeamMemberRole::Recruiter]);

        Sanctum::actingAs($alpha['owner']);
        foreach (['offer', 'offer-accepted', 'hired'] as $stage) {
            $this->patchJson(self::API.'/applications/'.$hired->id.'/stage', ['stage_key' => $stage])->assertOk();
        }
        $this->getJson(self::API.'/analytics')->assertOk()
            ->assertJsonPath('data.metrics.jobs', 1)
            ->assertJsonPath('data.metrics.views', 8)
            ->assertJsonPath('data.metrics.applications', 2)
            ->assertJsonPath('data.metrics.offers', 1)
            ->assertJsonPath('data.metrics.hires', 1)
            ->assertJsonPath('data.company_structure.active_recruiters_count', 1)
            ->assertJsonPath('data.recruiter_activity', [['label' => $alpha['owner']->name, 'changes' => 3]]);

        Sanctum::actingAs($beta['owner']);
        $this->getJson(self::API.'/analytics')->assertOk()
            ->assertJsonPath('data.metrics.jobs', 1)
            ->assertJsonPath('data.metrics.views', 10)
            ->assertJsonPath('data.metrics.saves', 0)
            ->assertJsonPath('data.metrics.applications', 1)
            ->assertJsonPath('data.metrics.candidates', 1)
            ->assertJsonPath('data.metrics.offers', 0)
            ->assertJsonPath('data.metrics.accepted_offers', 0)
            ->assertJsonPath('data.metrics.hires', 0)
            ->assertJsonPath('data.metrics.time_to_hire_days', null)
            ->assertJsonPath('data.metrics.application_conversion_rate', 10)
            ->assertJsonPath('data.company_structure.active_recruiters_count', 0)
            ->assertJsonPath('data.jobs', [['label' => 'Beta Data Analyst', 'applications' => 1, 'hires' => 0, 'rejections' => 0]])
            ->assertJsonPath('data.sources.0.applications', 1)
            ->assertJsonCount(1, 'data.sources')
            ->assertJsonPath('data.trend.0.applications', 1)
            ->assertJsonPath('data.recruiter_activity', []);

        $this->getJson(self::API.'/analytics?job_id='.$alpha['job']->id)->assertOk()
            ->assertJsonPath('data.metrics.jobs', 0)
            ->assertJsonPath('data.metrics.views', 0)
            ->assertJsonPath('data.metrics.applications', 0)
            ->assertJsonPath('data.metrics.hires', 0)
            ->assertJsonPath('data.jobs', [])
            ->assertJsonPath('data.sources', [])
            ->assertJsonPath('data.trend', [])
            ->assertJsonPath('data.recruiter_activity', []);

        $this->getJson(self::API.'/reports?group=job')->assertOk()
            ->assertJsonPath('data', [['label' => 'Beta Data Analyst', 'applications' => 1, 'hires' => 0, 'rejections' => 0]]);
        foreach (['summary', 'month', 'source'] as $group) {
            $this->getJson(self::API.'/reports?group='.$group.'&job_id='.$alpha['job']->id.'&metrics[]=applications')->assertOk()
                ->assertJsonPath('data', $group === 'summary' ? ['applications' => 0] : []);
        }
        $csv = $this->get(self::API.'/reports?group=job&format=csv')->assertOk()->streamedContent();
        self::assertStringContainsString('Beta Data Analyst', $csv);
        self::assertStringNotContainsString('Alpha Platform Engineer', $csv);

        $this->getJson(self::API.'/dashboard')->assertOk()
            ->assertJsonPath('data.metrics.applications', 1)
            ->assertJsonPath('data.hiring.hired', 0)
            ->assertDontSee('Alpha Platform Engineer');

        $selected = '?company_id='.$alpha['owner']->company->id;
        $this->getJson(self::API.'/analytics'.$selected)->assertForbidden();
        $this->getJson(self::API.'/reports'.$selected)->assertForbidden();
        $this->getJson(self::API.'/dashboard'.$selected)->assertForbidden();
    }

    public function test_a_member_of_two_companies_works_only_inside_the_selected_one(): void
    {
        $alpha = $this->workspace('Alpha Platform Engineer');
        $beta = $this->workspace('Beta Data Analyst');
        $member = $this->employerWithoutCompany();
        foreach ([$alpha, $beta] as $workspace) {
            CompanyMember::factory()->for($workspace['owner']->company)->for($member)->create(['role' => TeamMemberRole::HrManager]);
        }
        $first = '?company_id='.$alpha['owner']->company->id;
        $second = '?company_id='.$beta['owner']->company->id;
        $before = $this->records($beta);
        $change = ['retain_until' => now()->addDays(60)->toDateString()];
        $scorecards = self::API.'/applications/'.$beta['application']->id.'/scorecards';
        $ratings = ['template_id' => $beta['template'], 'ratings' => [['criterion' => 'Judgement', 'score' => 2]]];

        Sanctum::actingAs($member);
        $this->getJson(self::API.'/talent-pool'.$first)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $alpha['list']);
        $this->getJson(self::API.'/talent-pool/'.$beta['list'].$first)->assertNotFound();
        $this->putJson(self::API."/talent-pool/{$beta['list']}/applications/{$beta['application']->id}".$first, $change)->assertNotFound();
        $this->putJson(self::API."/talent-pool/{$alpha['list']}/applications/{$beta['application']->id}".$first, $change)->assertNotFound();
        $this->deleteJson(self::API."/talent-pool/{$beta['list']}/applications/{$beta['application']->id}".$first)->assertNotFound();

        $this->getJson(self::API.'/tasks'.$first)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $alpha['task']);
        $this->patchJson(self::API.'/tasks/'.$beta['task'].$first, ['status' => 'done'])->assertNotFound();
        $this->postJson(self::API.'/tasks'.$first, ['title' => 'Crossed', 'application_id' => $beta['application']->id])
            ->assertUnprocessable()->assertJsonValidationErrors('application_id');
        $this->postJson(self::API.'/tasks'.$first, ['title' => 'Crossed', 'job_id' => $beta['job']->id])
            ->assertUnprocessable()->assertJsonValidationErrors('job_id');

        $this->getJson(self::API.'/scorecards/templates'.$first)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $alpha['template']);
        $this->getJson($scorecards.$first)->assertNotFound();
        $this->putJson($scorecards.$first, $ratings)->assertNotFound();
        $this->putJson(self::API.'/applications/'.$alpha['application']->id.'/scorecards'.$first, $ratings)->assertNotFound();
        $this->getJson($this->comparison($beta['template'], [$alpha['application']->id, $beta['application']->id], $alpha['owner']->company->id))->assertNotFound();

        $this->getJson(self::API.'/analytics'.$first)->assertOk()->assertJsonPath('data.metrics.applications', 1)
            ->assertJsonPath('data.jobs.0.label', 'Alpha Platform Engineer')->assertJsonCount(1, 'data.jobs');
        $this->getJson(self::API.'/analytics'.$first.'&job_id='.$beta['job']->id)->assertOk()->assertJsonPath('data.metrics.applications', 0);
        self::assertSame($before, $this->records($beta));

        // The same member and the same identifiers work once the owning company is selected.
        $this->getJson(self::API.'/talent-pool/'.$beta['list'].$second)->assertOk()->assertJsonCount(1, 'data');
        $this->patchJson(self::API.'/tasks/'.$beta['task'].$second, ['status' => 'done'])->assertOk();
        $this->putJson($scorecards.$second, $ratings)->assertOk();
        $this->getJson(self::API.'/analytics'.$second)->assertOk()->assertJsonPath('data.jobs.0.label', 'Beta Data Analyst');
    }

    /**
     * One company with a vacancy, an application, a talent pool entry, a task and an assessment, all written through the API.
     *
     * @return array{owner: User, job: JobListing, application: Application, list: int, task: int, template: int}
     */
    private function workspace(string $title, int $views = 0): array
    {
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create([
            'title' => $title, 'views_count' => $views, 'published_at' => now()->subDays(10),
        ]);
        $application = $this->applicant($job);
        $prefix = strtok($title, ' ');

        Sanctum::actingAs($owner);
        $list = $this->postJson(self::API.'/talent-pool', ['name' => $prefix.' reserve'])->assertCreated()->json('data.id');
        $this->putJson(self::API."/talent-pool/{$list}/applications/{$application->id}", [
            'retain_until' => now()->addDays(30)->toDateString(), 'tags' => [$prefix.' tag'],
        ])->assertOk();
        $task = $this->postJson(self::API.'/tasks', [
            'title' => $prefix.' follow up', 'application_id' => $application->id,
        ])->assertCreated()->json('data.id');
        $template = $this->postJson(self::API.'/scorecards/templates', [
            'name' => $prefix.' interview', 'criteria' => ['Judgement'],
        ])->assertCreated()->json('data.id');
        $this->putJson(self::API.'/applications/'.$application->id.'/scorecards', [
            'template_id' => $template, 'ratings' => [['criterion' => 'Judgement', 'score' => 4]],
        ])->assertOk();

        return compact('owner', 'job', 'application', 'list', 'task', 'template');
    }

    private function applicant(JobListing $job): Application
    {
        return Application::factory()->for($job, 'job')->for($this->seeker())->create(['created_at' => now()->subDays(5)]);
    }

    /** @param list<int> $applications */
    private function comparison(int $template, array $applications, ?int $company = null): string
    {
        return self::API.'/scorecards/compare?'.http_build_query(array_filter([
            'company_id' => $company, 'template_id' => $template, 'application_ids' => $applications,
        ]));
    }

    /**
     * Stored state of one company, to prove that refused requests changed nothing.
     *
     * @param  array{owner: User, application: Application, list: int}  $workspace
     * @return array<string, list<array<string, mixed>>>
     */
    private function records(array $workspace): array
    {
        $company = $workspace['owner']->company->id;
        $queries = [
            'lists' => RecruitmentTalentList::query()->where('company_id', $company),
            'entries' => RecruitmentTalentEntry::query()->where('list_id', $workspace['list']),
            'tasks' => RecruitmentTask::query()->where('company_id', $company),
            'templates' => RecruitmentScorecardTemplate::query()->where('company_id', $company),
            'scorecards' => RecruitmentScorecard::query()->where('application_id', $workspace['application']->id),
        ];

        return array_map(static fn ($query): array => $query->orderBy('id')->get()->map->getAttributes()->all(), $queries);
    }
}
