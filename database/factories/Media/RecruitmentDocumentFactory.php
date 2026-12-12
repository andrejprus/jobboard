<?php

namespace Database\Factories\Media;

use App\Enums\Media\DocumentPurpose;
use App\Enums\Media\DocumentSubject;
use App\Models\Jobs\JobListing;
use App\Models\Media\RecruitmentDocument;
use App\Services\Media\Recruitment\DocumentContent;
use App\Services\Media\Recruitment\DocumentFiles;
use App\Services\Media\Recruitment\DocumentScope;
use Database\Seeders\Support\RecruitmentSamples;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use WeakMap;

/** @extends Factory<RecruitmentDocument> */
final class RecruitmentDocumentFactory extends Factory
{
    /** @return array<string,mixed> */
    public function definition(): array
    {
        return [
            'job_id' => JobListing::factory()->published(),
            'purpose' => DocumentPurpose::JobDescription,
            'name' => 'DEMONSTRATION SAMPLE · Job description',
            'sample_key' => 'factory.'.Str::uuid(),
            'mime' => DocumentContent::PDF,
        ];
    }

    public function forJob(JobListing $job): self
    {
        return $this->state(['job_id' => $job->id]);
    }

    public function configure(): static
    {
        $contents = new WeakMap;

        return $this->afterMaking(static function (RecruitmentDocument $item) use ($contents): void {
            if (! app()->environment('local', 'testing')) {
                throw new RuntimeException('Sample recruitment documents require a demonstration environment.');
            }
            $job = JobListing::query()->with(RecruitmentSamples::relations())->findOrFail($item->job_id);
            $scope = new DocumentScope(DocumentSubject::Job, $job, $job->company_id, $job->company->user_id, [$item->purpose], jobId: $job->id);
            $contents[$item] = RecruitmentSamples::document($item->purpose, $job, $job, $item->sample_key)->bytes;
            $item->subject()->associate($job);
            $item->forceFill([
                ...$scope->binding(), 'uploaded_by' => $scope->actorId,
                'path' => DocumentFiles::path($scope, $item->mime),
                'size_bytes' => strlen($contents[$item]), 'sha256' => hash('sha256', $contents[$item]),
            ]);
        })->afterCreating(static function (RecruitmentDocument $item) use ($contents): void {
            if (! Storage::disk('local')->put($item->path, $contents[$item], 'private')) {
                throw new RuntimeException('Unable to write the sample recruitment document.');
            }
        });
    }
}
