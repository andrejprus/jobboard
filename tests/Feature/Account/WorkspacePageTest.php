<?php

namespace Tests\Feature\Account;

use App\Enums\Identity\AdminLevel;
use App\Models\Jobs\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class WorkspacePageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_candidate_initial_html_has_localized_heading_personal_counts_and_real_links(): void
    {
        $user = $this->seeker();
        $this->actingAs($user)->get('/candidate/applications?lang=lt', ['Accept-Language' => 'en'])
            ->assertOk()->assertHeader('Content-Language', 'lt')->assertSee('id="workspace-page-content"', false)
            ->assertSee('<h1>Mano kandidatūros</h1>', false)->assertSee('<dd>0</dd>', false)
            ->assertSee('href="/candidate/resumes/_/lang/lt"', false)->assertDontSee($user->email);
        foreach (['/profile' => 'My profile', '/chat' => 'Messages', '/account' => 'Account security',
            '/account/sessions' => 'Active sessions', '/candidate/saved-searches/matches' => 'New jobs from your searches'] as $url => $title) {
            $this->get($url.'?lang=en')->assertOk()->assertSee("<h1>$title</h1>", false);
        }
        $this->get('/admin/users?lang=en')->assertSeeText('That area is not available for your account')
            ->assertDontSee('href="/admin/users', false)->assertDontSee('<dd>', false)->assertSee('<footer', false);
    }

    public function test_employer_links_and_statistics_are_restricted_to_selected_company(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        $foreign = JobListing::factory()->for($other->company)->create();
        $this->actingAs($owner)->get('/employer/jobs?lang=en&company_id='.$owner->company->id)
            ->assertOk()->assertSee('<h1>Jobs</h1>', false)->assertSee('<dd>1</dd>', false)
            ->assertSee('href="/employer/jobs/new/_/lang/en/company_id/'.$owner->company->id.'"', false);
        $this->get('/jobs/create?lang=en')->assertSee('<h1>Post a job</h1>', false);
        $this->get('/jobs/'.$job->id.'/match?lang=en')->assertSee('<h1>Candidate matches</h1>', false);
        foreach (['/employer/jobs?company_id='.$other->company->id, '/jobs/'.$foreign->id.'/match', '/employer/jobs?company_id[]=1'] as $url) {
            $this->get($url, ['Accept-Language' => 'en'])->assertSeeText('That area is not available for your account')
                ->assertDontSee($foreign->title)->assertDontSee('<dd>', false);
        }
        $candidate = $this->seeker();
        $this->get('/candidates/'.$candidate->id.'?lang=en')->assertSee('<h1>Candidate search</h1>', false)
            ->assertDontSee($candidate->email)->assertDontSee($candidate->name);
    }

    public function test_admin_navigation_and_statistics_follow_admin_level(): void
    {
        $this->actingAs($this->admin(AdminLevel::Translator))->get('/admin?lang=en')
            ->assertSee('<h1>Translations</h1>', false)->assertDontSee('href="/admin/users', false)->assertDontSee('<footer', false);
        $this->get('/admin/translation-terminology?lang=en')->assertSee('<h1>Translation terminology</h1>', false);
        $this->get('/admin/users?lang=en')->assertSeeText('That area is not available for your account')
            ->assertDontSee('<dd>', false);
        $this->actingAs($this->admin())->get('/admin/users?lang=en')
            ->assertSee('<h1>Users</h1>', false)->assertSee('<dd>2</dd>', false)->assertDontSee('<footer', false);
        $this->get('/changelog?lang=en')->assertOk()->assertSee('<footer', false);
    }

    public function test_anonymous_blocked_and_expired_sessions_receive_no_workspace_data(): void
    {
        $marker = 'id="workspace-page-content"';
        $this->get('/candidate')->assertDontSee($marker, false);
        $this->actingAs($this->seeker(['blocked_at' => now()]))->get('/candidate')->assertDontSee($marker, false);
        $this->actingAs($this->seeker())->withSession(['identity.two_factor.version' => 'stale'])
            ->get('/candidate')->assertDontSee($marker, false);
    }
}
