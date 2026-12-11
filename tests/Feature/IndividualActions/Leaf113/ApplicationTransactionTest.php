<?php

namespace Tests\Feature\IndividualActions\Leaf113;

use App\Actions\Applications\SubmitApplication;
use App\Data\Applications\ApplicationSubmission;
use App\Models\Applications\Application;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class ApplicationTransactionTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['blocked_at'])]
    #[TestWith(['account_deleted_at'])]
    public function test_a_stale_request_cannot_submit_after_its_account_is_disabled(string $accountMarker): void
    {
        $disk = Storage::fake('local');
        Mail::fake();
        $job = JobListing::factory()->for($this->employer()->company)->create();
        $staleCandidate = $this->seeker();
        User::query()->whereKey($staleCandidate->id)->update([$accountMarker => now()]);
        $upload = UploadedFile::fake()->create('resume.pdf', 30, 'application/pdf');
        $input = new ApplicationSubmission(upload: ['path' => $upload->getPathname(), 'name' => $upload->hashName()]);

        try {
            app(SubmitApplication::class)->handle($staleCandidate, (string) $job->id, $input);
            $this->fail('An inactive account submitted an application.');
        } catch (HttpExceptionInterface $error) {
            $this->assertSame(403, $error->getStatusCode());
        }

        $this->assertDatabaseCount(Application::class, 0);
        $this->assertSame([], $disk->allFiles('resumes'));
        Mail::assertNothingSent();
    }

    public function test_a_rollback_removes_the_uploaded_file_and_never_notifies_the_employer(): void
    {
        $disk = Storage::fake('local');
        Mail::fake();
        $job = JobListing::factory()->for($this->employer()->company)->create();
        Sanctum::actingAs($this->seeker());

        DB::beginTransaction();
        try {
            $id = $this->postJson("/api/jobs/{$job->id}/apply", [
                'resume' => UploadedFile::fake()->create('resume.pdf', 30, 'application/pdf'),
            ])->assertCreated()->json('application.id');

            $path = Application::findOrFail($id)->resume_path;
            $disk->assertExists($path);
            Mail::assertNothingSent();
        } finally {
            DB::rollBack();
        }

        $disk->assertMissing($path);
        $this->assertDatabaseMissing(Application::class, ['id' => $id]);
        Mail::assertNothingSent();
    }
}
