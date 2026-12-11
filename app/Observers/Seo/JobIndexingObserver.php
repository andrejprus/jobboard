<?php

namespace App\Observers\Seo;

use App\Actions\Seo\Indexing\QueueJobIndexing;
use App\Models\Jobs\JobListing;

final readonly class JobIndexingObserver
{
    public function __construct(private QueueJobIndexing $queue) {}

    public function created(JobListing $job): void
    {
        if (QueueJobIndexing::captures() && $job->isAvailable()) {
            $id = (int) $job->getKey();
            $job->getConnection()->afterCommit(fn () => $this->queue->record($id));
        }
    }

    public function updated(JobListing $job): void
    {
        if (! QueueJobIndexing::captures() || array_diff_key($job->getChanges(), ['updated_at' => true]) === []) {
            return;
        }

        $id = (int) $job->getKey();
        $slug = $job->getRawOriginal('slug');
        $previouslyEligible = false;
        if ($job->wasChanged(['slug', 'status', 'is_draft', 'moderation_status', 'archived_at', 'paused_at', 'expires_at', 'published_at', 'company_id'])) {
            $previous = $job->newInstance([], true)->setRawAttributes($job->getRawOriginal(), true);
            $previouslyEligible = $previous->isAvailable() && $this->queue->eligible($previous);
        }
        $job->getConnection()->afterCommit(fn () => $this->queue->record($id, $slug, $previouslyEligible));
    }

    public function deleting(JobListing $job): void
    {
        if (QueueJobIndexing::captures() && $job->isAvailable()) {
            $this->queue->eligible($job);
        }
    }

    public function deleted(JobListing $job): void
    {
        if (! QueueJobIndexing::captures()) {
            return;
        }

        $id = (int) $job->getKey();
        $slug = $job->slug;
        $previouslyEligible = $job->isAvailable() && $this->queue->eligible($job);
        $job->getConnection()->afterCommit(fn () => $this->queue->record($id, $slug, $previouslyEligible));
    }
}
