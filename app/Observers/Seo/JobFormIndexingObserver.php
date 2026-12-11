<?php

namespace App\Observers\Seo;

use App\Actions\Seo\Indexing\QueueJobIndexing;
use App\Models\Jobs\JobFormDetails;

final readonly class JobFormIndexingObserver
{
    public function __construct(private QueueJobIndexing $queue) {}

    public function created(JobFormDetails $form): void
    {
        $this->record($form);
    }

    public function updated(JobFormDetails $form): void
    {
        if ($form->wasChanged('data')) {
            $this->record($form, $form->newInstance([], true)->setRawAttributes($form->getRawOriginal(), true));
        }
    }

    public function deleted(JobFormDetails $form): void
    {
        $this->record($form, clone $form);
    }

    private function record(JobFormDetails $form, ?JobFormDetails $former = null): void
    {
        if (QueueJobIndexing::captures()) {
            $id = (int) $form->getKey();
            $form->getConnection()->afterCommit(fn () => $this->queue->record($id, formerForm: $former));
        }
    }
}
