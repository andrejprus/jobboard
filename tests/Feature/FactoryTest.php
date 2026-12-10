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
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FactoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_factory_defaults_and_states(): void
    {
        $user = User::factory()->create();
        $this->assertSame(\App\Enums\Identity\UserRole::Seeker, $user->role);
        $this->assertNotNull($user->email_verified_at);
        $this->assertTrue(Hash::check('password', $user->password));
        $this->assertNotEmpty($user->remember_token);

        $this->assertSame(\App\Enums\Identity\UserRole::Seeker, User::factory()->seeker()->make()->role);
        $this->assertSame(\App\Enums\Identity\UserRole::Employer, User::factory()->employer()->make()->role);
        $this->assertNull(User::factory()->unverified()->make()->email_verified_at);
        $this->assertSame(\App\Enums\Identity\UserRole::Employer, User::factory()->employer()->unverified()->make()->role);
    }

    public function test_regression_company_factory_owner_is_an_employer_and_new_factories_exist(): void
    {
        $company = Company::factory()->create();
        $this->assertSame(\App\Enums\Identity\UserRole::Employer, $company->user->role);
        $this->assertStringStartsWith(\Illuminate\Support\Str::slug($company->name).'-', $company->slug);

        $this->assertInstanceOf(Skill::class, Skill::factory()->create());
        $this->assertInstanceOf(Application::class, Application::factory()->create());
        $this->assertInstanceOf(Conversation::class, Conversation::factory()->create());
        $this->assertInstanceOf(Message::class, Message::factory()->create());
        $this->assertInstanceOf(ResumeAlert::class, ResumeAlert::factory()->create());
    }

    public function test_job_listing_category_and_job_type_factories(): void
    {
        $job = JobListing::factory()->create();
        $this->assertSame(\App\Enums\Jobs\JobStatus::Active, $job->status);
        $this->assertNotNull($job->company);
        $this->assertInstanceOf(Category::class, $job->category);
        $this->assertInstanceOf(JobType::class, $job->jobType);
        $this->assertStringStartsWith(\Illuminate\Support\Str::slug($job->title).'-', $job->slug);
        $this->assertMatchesRegularExpression('/^\$\d+k - \$\d+k$/', $job->salary_range);

        $category = Category::factory()->create();
        $this->assertSame(\Illuminate\Support\Str::slug($category->name), $category->slug);
        $type = JobType::factory()->create();
        $this->assertSame(\Illuminate\Support\Str::slug($type->name), $type->slug);
    }

    public function test_application_conversation_message_and_alert_factories_build_consistent_data(): void
    {
        $application = Application::factory()->create();
        $this->assertSame(\App\Enums\Identity\UserRole::Seeker, $application->user->role);
        $this->assertSame(\App\Enums\Applications\ApplicationStatus::Pending, $application->status);
        $this->assertStringStartsWith('resumes/', $application->resume_path);
        $this->assertNotNull($application->job);

        $conversation = Conversation::factory()->create();
        $this->assertSame(\App\Enums\Identity\UserRole::Employer, $conversation->employer->role);
        $this->assertSame(\App\Enums\Identity\UserRole::Seeker, $conversation->seeker->role);
        $this->assertNull($conversation->job_listing_id);

        $message = Message::factory()->for($conversation)->create();
        $this->assertSame($conversation->employer_id, $message->sender_id);
        $this->assertNotEmpty($message->content);

        $alert = ResumeAlert::factory()->create();
        $this->assertSame(\App\Enums\Identity\UserRole::Employer, $alert->user->role);
        $this->assertSame('PHP AND Laravel', $alert->keywords);
        $this->assertNull($alert->search_criteria);

        $skills = Skill::factory()->count(5)->create();
        $this->assertCount(5, $skills->pluck('name')->unique());
    }
}
