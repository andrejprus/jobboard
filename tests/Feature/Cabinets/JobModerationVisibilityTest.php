<?php

namespace Tests\Feature\Cabinets;

use App\Enums\Moderation\ModerationStatus;
use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class JobModerationVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private JobListing $visible;

    private JobListing $hidden;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = $this->employer();
        $this->visible = JobListing::factory()->for($this->owner->company)->create(['title' => 'Visible job']);
        $this->hidden = JobListing::factory()->for($this->owner->company)->create([
            'title' => 'Hidden job',
            'moderation_status' => 'hidden',
            'moderation_note' => 'internal: fake salary',
            'moderated_by' => $this->admin()->id,
            'moderated_at' => now(),
        ]);
    }

    public function test_scopes(): void
    {
        $stranger = $this->employer();
        $noCompany = $this->employerWithoutCompany();

        $this->assertSame([$this->visible->id], JobListing::approved()->pluck('id')->all());
        $this->assertSame([$this->visible->id], JobListing::visibleTo(null)->pluck('id')->all());
        $this->assertSame([$this->visible->id], JobListing::visibleTo($stranger)->pluck('id')->all());
        $this->assertSame([$this->visible->id], JobListing::visibleTo($noCompany)->pluck('id')->all());
        $this->assertSame([$this->visible->id], JobListing::visibleTo($this->admin())->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$this->visible->id, $this->hidden->id], JobListing::visibleTo($this->owner)->pluck('id')->all());
        $this->assertSame(ModerationStatus::Hidden, $this->hidden->fresh()->moderation_status);
        $this->assertSame(ModerationStatus::Approved, JobListing::factory()->create()->fresh()->moderation_status, 'new jobs default to approved');
    }

    public function test_the_public_list_excludes_hidden_jobs(): void
    {
        $response = $this->getJson('/api/jobs')->assertOk();

        $this->assertSame([$this->visible->id], collect($response->json('data'))->pluck('id')->all());
        $this->getJson('/api/jobs?search=Hidden')->assertOk()->assertJsonCount(0, 'data');

        // The owner sees the same public list.
        Sanctum::actingAs($this->owner);
        $this->assertSame([$this->visible->id], collect($this->getJson('/api/jobs')->json('data'))->pluck('id')->all());
    }

    public function test_a_hidden_job_page_is_404_for_everybody_but_its_owner(): void
    {
        $this->getJson("/api/jobs/{$this->visible->slug}")->assertOk()->assertJsonPath('data.id', $this->visible->id);
        $this->getJson("/api/jobs/{$this->hidden->slug}")->assertNotFound();

        foreach ([$this->seeker(), $this->employer(), $this->employerWithoutCompany(), $this->admin()] as $viewer) {
            Sanctum::actingAs($viewer);
            $this->getJson("/api/jobs/{$this->hidden->slug}")->assertNotFound();
        }

        Sanctum::actingAs($this->owner);
        $this->getJson("/api/jobs/{$this->hidden->slug}")->assertOk()->assertJsonPath('data.id', $this->hidden->id);
    }

    public function test_the_owner_with_only_a_bearer_token_still_sees_the_hidden_job(): void
    {
        $token = $this->owner->createToken('auth_token')->plainTextToken;
        $other = $this->employer()->createToken('auth_token')->plainTextToken;

        $this->forgetAuthentication();
        $this->withToken($token)->getJson("/api/jobs/{$this->hidden->slug}")->assertOk()->assertJsonPath('data.id', $this->hidden->id);

        $this->forgetAuthentication();
        $this->withToken($other)->getJson("/api/jobs/{$this->hidden->slug}")->assertNotFound();
    }

    public function test_company_pages_and_counts_exclude_hidden_jobs_and_internal_columns(): void
    {
        $this->visible->forceFill(['moderation_note' => 'internal: re-approved after a check'])->save();

        $page = $this->getJson("/api/companies/{$this->owner->company->slug}")->assertOk();
        $this->assertSame([$this->visible->id], collect($page->json('jobs'))->pluck('id')->all());
        $this->assertArrayNotHasKey('moderation_note', $page->json('jobs.0'));
        $this->assertArrayNotHasKey('moderated_by', $page->json('jobs.0'));
        $this->assertArrayNotHasKey('moderated_at', $page->json('jobs.0'));
        $this->assertArrayNotHasKey('verified_by', $page->json());

        $list = $this->getJson('/api/companies')->assertOk();
        $this->assertSame(1, collect($list->json('data'))->firstWhere('id', $this->owner->company->id)['jobs_count']);
    }

    public function test_applying_to_a_hidden_job_is_a_404_while_a_visible_job_is_still_open(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        Mail::fake();
        Sanctum::actingAs($this->seeker());
        $resume = fn () => UploadedFile::fake()->create('resume.pdf', 100, 'application/pdf');

        $this->postJson("/api/jobs/{$this->hidden->id}/apply", ['resume' => $resume()])->assertNotFound();
        $this->assertDatabaseCount(Application::class, 0);

        $this->postJson("/api/jobs/{$this->visible->id}/apply", ['resume' => $resume()])->assertCreated();
        $this->assertDatabaseCount(Application::class, 1);
    }

    public function test_the_owner_still_manages_the_hidden_job(): void
    {
        Sanctum::actingAs($this->owner);

        $inbox = $this->getJson('/api/employer/applications')->assertOk();
        $this->assertEqualsCanonicalizing([$this->visible->id, $this->hidden->id], collect($inbox->json())->pluck('id')->all());
        $row = collect($inbox->json())->firstWhere('id', $this->hidden->id);
        $this->assertSame('hidden', $row['moderation_status']);
        foreach (['moderation_note', 'moderated_by', 'moderated_at'] as $internal) {
            $this->assertArrayNotHasKey($internal, $row);
        }

        $this->putJson("/api/jobs/{$this->hidden->id}", ['title' => 'Better title'])->assertOk()->assertJsonPath('data.title', 'Better title');
        $this->assertSame(ModerationStatus::Hidden, $this->hidden->fresh()->moderation_status);
    }

    public function test_an_employer_cannot_unhide_a_job_or_set_moderation_fields(): void
    {
        Sanctum::actingAs($this->owner);

        $this->putJson("/api/jobs/{$this->hidden->id}", ['moderation_status' => 'approved', 'moderation_note' => '', 'moderated_by' => $this->owner->id])->assertOk();
        $fresh = $this->hidden->fresh();
        $this->assertSame(ModerationStatus::Hidden, $fresh->moderation_status);
        $this->assertSame('internal: fake salary', $fresh->moderation_note);

        $payload = [
            'title' => 'New job', 'company_name' => $this->owner->company->name, 'description' => 'Text', 'location' => 'Berlin',
            'category_id' => $this->visible->category_id, 'job_type_id' => $this->visible->job_type_id,
            'moderation_status' => 'hidden', 'moderation_note' => 'x', 'moderated_by' => $this->owner->id,
        ];
        $id = $this->postJson('/api/jobs', $payload)->assertCreated()->json('data.id');
        $created = JobListing::findOrFail($id);
        $this->assertSame(ModerationStatus::Approved, $created->moderation_status);
        $this->assertNull($created->moderation_note);
        $this->assertNull($created->moderated_by);

        // Mass assignment ignores the guarded columns; administrators set them with forceFill().
        $job = JobListing::create([...$payload, 'slug' => 'new-job-x', 'company_id' => $this->owner->company->id, 'status' => 'active']
            + ['salary_range' => null]);
        $this->assertSame(ModerationStatus::Approved, $job->fresh()->moderation_status);
    }

    public function test_verification_columns_of_a_company_are_guarded_and_hidden(): void
    {
        $admin = $this->admin();
        $company = Company::factory()->create();

        $company->update(['verified_at' => now(), 'verified_by' => $admin->id]);
        $this->assertNull($company->fresh()->verified_at);

        $company->forceFill(['verified_at' => now(), 'verified_by' => $admin->id])->save();
        $fresh = $company->fresh();
        $this->assertNotNull($fresh->verified_at);
        $this->assertTrue($fresh->verifier->is($admin));
        $this->assertArrayHasKey('verified_at', $fresh->toArray());
        $this->assertArrayNotHasKey('verified_by', $fresh->toArray());

        // Employers cannot verify themselves through the company endpoint.
        $owner = $this->employer();
        Sanctum::actingAs($owner);
        $this->putJson("/api/companies/{$owner->company->id}", ['name' => 'New name', 'verified_at' => now()->toDateTimeString(), 'verified_by' => $owner->id])->assertOk();
        $this->assertNull($owner->company->fresh()->verified_at);
    }

    public function test_moderator_relation_and_foreign_key_actions(): void
    {
        $moderator = $this->hidden->moderator;
        $this->assertTrue($this->hidden->moderator->is(User::findOrFail($this->hidden->moderated_by)));
        $this->assertNotNull($this->hidden->moderated_at);

        $company = Company::factory()->create();
        $company->forceFill(['verified_at' => now(), 'verified_by' => $moderator->id])->save();

        $moderator->delete();

        $this->assertNull($this->hidden->fresh()->moderated_by, 'moderated_by is nulled when the admin goes');
        $this->assertNull($company->fresh()->verified_by, 'verified_by is nulled when the admin goes');
        $this->assertModelExists($this->hidden);
        $this->assertModelExists($company);
    }
}
