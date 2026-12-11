<?php

namespace Tests\Feature\Contracts;

use App\Models\Applications\Application;
use App\Models\Audit\AuditLog;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Jobs\JobListing;
use App\Models\Resumes\Resume;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class ApiProtectedDocumentContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_application_download_uses_the_submitted_bytes_and_current_authority(): void
    {
        $disk = Storage::fake('local');
        $candidate = $this->seeker();
        $owner = $this->employer();
        $other = $this->employer();
        $staff = $this->employerWithoutCompany();
        $job = JobListing::factory()->for($owner->company)->create();
        $file = Resume::create(['user_id' => $candidate->id, 'title' => 'Fixture CV', 'language' => 'en']);
        $sentBytes = '%PDF-1.4 generated submitted contract fixture';
        foreach ([1 => $sentBytes, 2 => '%PDF-1.4 generated newer contract fixture'] as $number => $bytes) {
            $path = "resumes/contract-v{$number}.pdf";
            $disk->put($path, $bytes);
            $file->versions()->create([
                'version' => $number, 'path' => $path, 'original_name' => "cv-v{$number}.pdf",
                'format' => 'pdf', 'size_bytes' => strlen($bytes),
            ]);
        }
        $sent = $file->versions()->where('version', 1)->firstOrFail();
        $application = Application::factory()->for($candidate, 'user')->for($job, 'job')->create([
            'resume_path' => $sent->path, 'resume_version_id' => $sent->id,
        ]);
        $member = CompanyMember::create([
            'company_id' => $owner->company->id, 'user_id' => $staff->id, 'role' => 'recruiter',
            'permissions' => [], 'active' => true, 'joined_at' => now(),
        ]);
        $member->jobs()->attach($job);

        $pathParameters = ['application' => $application->id];
        $candidateRoute = route('audience.candidate.application-resume', $pathParameters, false);
        $employerRoute = route('audience.employer.application-resume', [...$pathParameters, 'company_id' => $owner->company->id], false);
        $adminRoute = route('audience.admin.applications.resume', $pathParameters, false);

        $this->getJson($candidateRoute)->assertUnauthorized();
        Sanctum::actingAs($this->seeker());
        $this->getJson($candidateRoute)->assertForbidden();
        Sanctum::actingAs($candidate);
        $this->get($candidateRoute)->assertOk()->assertDownload('cv-v1.pdf')
            ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertStreamedContent($sentBytes);

        Sanctum::actingAs($other);
        $this->getJson($employerRoute)->assertForbidden();
        Sanctum::actingAs($owner);
        $this->getJson(route('audience.employer.application-resume', [...$pathParameters, 'company_id' => $other->company->id], false))
            ->assertForbidden();
        $this->get($employerRoute)->assertOk()->assertDownload('cv-v1.pdf')->assertStreamedContent($sentBytes);
        Sanctum::actingAs($staff);
        $this->get($employerRoute)->assertOk()->assertStreamedContent($sentBytes);
        $member->update(['active' => false]);
        $this->getJson($employerRoute)->assertForbidden();

        Sanctum::actingAs($this->admin('moderator'));
        $this->postJson($adminRoute, ['justification' => 'Review the submitted contract fixture.'])->assertForbidden();
        $admin = $this->admin();
        Sanctum::actingAs($admin);
        $this->postJson($adminRoute, ['justification' => 'Too short'])->assertUnprocessable()
            ->assertJsonValidationErrors('justification');
        $this->assertDatabaseMissing(AuditLog::class, ['action' => 'applications.resume.downloaded', 'subject_id' => $application->id]);
        $this->postJson($adminRoute, ['justification' => 'Review the submitted contract fixture.'])
            ->assertOk()->assertDownload('cv-v1.pdf')->assertStreamedContent($sentBytes);
        $audit = AuditLog::query()->where('action', 'applications.resume.downloaded')->sole();
        $this->assertSame($admin->id, $audit->actor_id);
        $this->assertSame($application->id, $audit->subject_id);
        $this->assertSame('Review the submitted contract fixture.', $audit->meta['justification']);
        $this->assertTrue($audit->meta['sensitive']);

        Sanctum::actingAs($candidate);
        $this->patchJson(route('audience.candidate.applications.withdraw', ['id' => $application->id], false))->assertOk();
        $this->get($candidateRoute)->assertOk()->assertStreamedContent($sentBytes);
        Sanctum::actingAs($owner);
        $this->getJson($employerRoute)->assertForbidden();
    }
}
