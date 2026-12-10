<?php

namespace Tests\Feature;

use App\Models\Applications\Application;
use App\Models\JobCategories\Category;
use App\Models\Companies\Company;
use App\Models\Messaging\Conversation;
use App\Models\Jobs\JobListing;
use App\Models\JobCategories\JobType;
use App\Models\Messaging\Message;
use App\Models\Notifications\ResumeAlert;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ModelRelationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_relations_and_casts(): void
    {
        $employer = $this->employer();
        $seeker = $this->seeker();
        $skill = Skill::factory()->create();
        $seeker->skills()->attach($skill);
        $application = Application::factory()->for($seeker)->create();
        $alert = ResumeAlert::factory()->for($employer)->create();
        $conversation = Conversation::factory()->create(['employer_id' => $employer->id, 'seeker_id' => $seeker->id]);
        $message = Message::factory()->for($conversation)->create(['sender_id' => $seeker->id]);

        $this->assertInstanceOf(HasOne::class, $employer->company());
        $this->assertInstanceOf(Company::class, $employer->company);
        $this->assertInstanceOf(BelongsToMany::class, $seeker->skills());
        $this->assertSame([$skill->id], $seeker->skills->modelKeys());
        $this->assertInstanceOf(HasMany::class, $seeker->applications());
        $this->assertSame([$application->id], $seeker->applications->modelKeys());
        $this->assertInstanceOf(HasMany::class, $employer->resumeAlerts());
        $this->assertSame([$alert->id], $employer->resumeAlerts->modelKeys());
        $this->assertInstanceOf(HasMany::class, $employer->employerConversations());
        $this->assertSame([$conversation->id], $employer->employerConversations->modelKeys());
        $this->assertSame([], $employer->seekerConversations->modelKeys());
        $this->assertSame([$conversation->id], $seeker->seekerConversations->modelKeys());
        $this->assertInstanceOf(HasMany::class, $seeker->messages());
        $this->assertSame([$message->id], $seeker->messages->modelKeys());

        $this->assertInstanceOf(Carbon::class, $seeker->email_verified_at);
        $this->assertArrayNotHasKey('password', $seeker->toArray());
        $this->assertArrayNotHasKey('remember_token', $seeker->toArray());
        $seeker->update(['password' => 'new-password']);
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('new-password', $seeker->fresh()->password));
    }

    public function test_company_job_listing_and_lookup_relations(): void
    {
        $company = Company::factory()->create();
        $job = JobListing::factory()->for($company)->create();
        $skill = Skill::factory()->create();
        $job->skills()->attach($skill);
        $application = Application::factory()->for($job, 'job')->create();

        $this->assertInstanceOf(HasMany::class, $company->jobs());
        $this->assertSame([$job->id], $company->jobs->modelKeys());
        $this->assertInstanceOf(BelongsTo::class, $company->user());
        $this->assertSame($company->user_id, $company->user->id);

        $this->assertTrue($job->company->is($company));
        $this->assertInstanceOf(Category::class, $job->category);
        $this->assertInstanceOf(JobType::class, $job->jobType);
        $this->assertInstanceOf(HasMany::class, $job->applications());
        $this->assertSame([$application->id], $job->applications->modelKeys());
        $this->assertInstanceOf(BelongsToMany::class, $job->skills());
        $this->assertSame([$skill->id], $job->skills->modelKeys());

        $this->assertTrue($application->job->is($job));
        $this->assertSame(\App\Enums\Identity\UserRole::Seeker, $application->user->role);

        $this->assertInstanceOf(BelongsToMany::class, $skill->jobs());
        $this->assertSame([$job->id], $skill->jobs->modelKeys());
        $seeker = $this->seeker();
        $seeker->skills()->attach($skill);
        $this->assertInstanceOf(BelongsToMany::class, $skill->users());
        $this->assertSame([$seeker->id], $skill->users->modelKeys());
    }

    public function test_conversation_message_and_alert_relations(): void
    {
        $job = JobListing::factory()->create();
        $conversation = Conversation::factory()->create(['job_listing_id' => $job->id]);
        $message = Message::factory()->for($conversation)->create();

        $this->assertSame(\App\Enums\Identity\UserRole::Employer, $conversation->employer->role);
        $this->assertSame(\App\Enums\Identity\UserRole::Seeker, $conversation->seeker->role);
        $this->assertTrue($conversation->jobListing->is($job));
        $this->assertInstanceOf(HasMany::class, $conversation->messages());
        $this->assertSame([$message->id], $conversation->messages->modelKeys());
        $this->assertTrue($message->conversation->is($conversation));
        $this->assertTrue($message->sender->is($conversation->employer));

        $alert = ResumeAlert::factory()->create(['search_criteria' => ['skills' => [1]]]);
        $this->assertSame(['skills' => [1]], $alert->fresh()->search_criteria);
        $this->assertSame(\App\Enums\Identity\UserRole::Employer, $alert->user->role);
    }

    public function test_a_new_message_touches_its_conversation(): void
    {
        $conversation = Conversation::factory()->create(['updated_at' => now()->subDay()]);
        $before = $conversation->updated_at;

        Message::factory()->for($conversation)->create();

        $this->assertTrue($conversation->fresh()->updated_at->greaterThan($before));
    }
}
