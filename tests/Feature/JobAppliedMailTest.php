<?php

namespace Tests\Feature;

use App\Mail\JobAppliedMail;
use App\Models\Application;
use App\Models\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobAppliedMailTest extends TestCase
{
    use RefreshDatabase;

    private function application(array $attributes = []): Application
    {
        $employer = $this->employer(['name' => 'Erica Employer']);
        $job = JobListing::factory()->for($employer->company)->create(['title' => 'Vue Developer']);
        $seeker = $this->seeker(['name' => 'Sam Seeker', 'email' => 'sam@example.com']);

        return Application::factory()->for($job, 'job')->for($seeker)->create($attributes);
    }

    public function test_envelope_content_and_attachments(): void
    {
        config(['app.frontend_url' => 'https://spa.example/']);
        $mail = new JobAppliedMail($this->application());

        $this->assertSame('New Job Application: Vue Developer', $mail->envelope()->subject);
        $this->assertSame('emails.job-applied', $mail->content()->markdown);
        $this->assertSame(['dashboardUrl' => 'https://spa.example/employer/dashboard'], $mail->content()->with);
        $this->assertSame([], $mail->attachments());
        $mail->assertHasSubject('New Job Application: Vue Developer');
    }

    public function test_regression_email_renders_markdown_and_links_to_the_employer_dashboard(): void
    {
        config(['app.frontend_url' => 'https://spa.example']);
        $mail = new JobAppliedMail($this->application(['cover_letter' => 'I build SPAs.']));

        $html = $mail->render();

        $this->assertStringNotContainsString('<pre', $html);
        $this->assertStringNotContainsString('<code', $html);
        $this->assertMatchesRegularExpression('/<h1[^>]*>New Job Application Received<\/h1>/', $html);
        $this->assertMatchesRegularExpression('/<li[^>]*>\s*<strong[^>]*>Name:<\/strong> Sam Seeker<\/li>/', $html);
        $this->assertMatchesRegularExpression('/<strong[^>]*>Vue Developer<\/strong>/', $html);
        $this->assertMatchesRegularExpression('/<a href="https:\/\/spa\.example\/employer\/dashboard"[^>]*class="button/', $html);
        $this->assertStringNotContainsString('/employer/applications', $html);

        $mail->assertSeeInHtml('Hello Erica Employer,', false);
        $mail->assertSeeInHtml('I build SPAs.');
        $mail->assertSeeInHtml('View Applications');
        $mail->assertSeeInText('sam@example.com');
    }

    public function test_email_mentions_a_missing_cover_letter(): void
    {
        $mail = new JobAppliedMail($this->application(['cover_letter' => null]));

        $mail->assertSeeInHtml('No cover letter provided.');
    }
}
