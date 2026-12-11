<?php

namespace Tests\Feature\IndividualActions\Leaf112;

use App\Models\Resumes\Resume;
use App\Models\Resumes\ResumeVersion;
use App\Models\Resumes\ResumeWriteRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

final class ResumeActionsTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/candidate/resumes';

    public function test_a_retry_key_only_creates_one_resume_and_one_version_per_target(): void
    {
        Storage::fake('local');
        $candidate = $this->seeker();
        Sanctum::actingAs($candidate);

        $headers = ['Idempotency-Key' => 'write-1'];
        $upload = ['title' => 'Candidate CV', 'language' => 'en', ...$this->document('First summary')];
        $resume = $this->postJson(self::API, $upload, $headers)->assertCreated()->json('data.id');
        $this->postJson(self::API, $upload, $headers)->assertCreated()->assertJsonPath('data.id', $resume);
        $this->postJson(self::API, [...$upload, 'title' => 'Different title'], $headers)->assertConflict();

        $url = self::API.'/'.$resume.'/versions';
        $version = $this->document('Second summary');
        $created = $this->postJson($url, $version, $headers)->assertCreated();
        $versionId = $created->json('data.versions.0.id');
        $this->postJson($url, $version, $headers)->assertCreated()->assertJsonPath('data.versions.0.id', $versionId);
        $this->postJson($url, $this->document('Different version'), $headers)->assertConflict();

        $this->assertDatabaseCount(Resume::class, 1);
        $this->assertDatabaseCount(ResumeVersion::class, 2);
        $this->assertCount(2, Storage::disk('local')->files('resumes'));

        Sanctum::actingAs($this->seeker());
        $this->postJson($url, $version, $headers)->assertNotFound();
        $this->postJson(self::API, $upload, $headers)->assertCreated();
        $this->assertDatabaseCount(Resume::class, 2);
    }

    public function test_explicit_uploads_without_retry_keys_remain_independent(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->seeker());

        $upload = ['title' => 'Candidate CV', 'language' => 'en', ...$this->document('Summary')];
        $first = $this->postJson(self::API, $upload)->assertCreated()->assertJsonPath('data.is_default', true)->json('data.id');
        $second = $this->postJson(self::API, $upload)->assertCreated()->assertJsonPath('data.is_default', false)->json('data.id');
        $this->assertNotSame($first, $second);

        $this->postJson(self::API, $upload, ['Idempotency-Key' => 'contains spaces'])
            ->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
        $this->assertDatabaseCount(Resume::class, 2);
    }

    public function test_a_failed_version_write_rolls_back_the_resume_and_cleans_the_staged_file(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->seeker());
        Event::listen('eloquent.creating: '.ResumeVersion::class, static function (): never {
            throw new RuntimeException('Deliberate version write failure');
        });

        $this->withoutExceptionHandling();
        try {
            $this->postJson(self::API, ['title' => 'Unwritten CV', 'language' => 'en', ...$this->document('Summary')], ['Idempotency-Key' => 'failed']);
            $this->fail('The write must propagate the storage transaction failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Deliberate version write failure', $exception->getMessage());
        }

        $this->assertDatabaseCount(Resume::class, 0);
        $this->assertDatabaseCount(ResumeWriteRequest::class, 0);
        $this->assertSame([], Storage::disk('local')->files('resumes'));
    }

    public function test_a_parent_rollback_drops_the_document_and_idempotency_record(): void
    {
        Storage::fake('local');
        Sanctum::actingAs($this->seeker());

        try {
            DB::transaction(function () {
                $this->postJson(self::API, ['title' => 'Uncommitted CV', 'language' => 'en', ...$this->document('Summary')], ['Idempotency-Key' => 'rollback'])
                    ->assertCreated();
                throw new RuntimeException('Roll back parent');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('Roll back parent', $exception->getMessage());
        }

        $this->assertDatabaseCount(Resume::class, 0);
        $this->assertDatabaseCount(ResumeWriteRequest::class, 0);
        $this->assertSame([], Storage::disk('local')->files('resumes'));
    }

    private function document(string $summary): array
    {
        return ['template' => 'classic', 'content' => ['name' => 'Applicant', 'summary' => $summary]];
    }
}
