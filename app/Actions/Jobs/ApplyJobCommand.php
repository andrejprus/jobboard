<?php

namespace App\Actions\Jobs;

use App\Enums\Jobs\JobCommand;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use Carbon\CarbonInterface;

final readonly class ApplyJobCommand
{
    public function __construct(
        private CopyJob $copy,
        private PublishJob $publish,
        private PauseJob $pause,
        private ExtendJob $extend,
        private CloseJob $close,
        private ArchiveJob $archive,
    ) {}

    public function handle(JobListing $job, User $actor, JobCommand $command, ?CarbonInterface $deadline): JobListing
    {
        return match ($command) {
            JobCommand::Copy => $this->copy->handle($job, $actor),
            JobCommand::Publish => $this->publish->handle($job, $actor),
            JobCommand::Pause => $this->pause->handle($job, $actor),
            JobCommand::Extend => $this->extend->handle($job, $actor, $deadline ?? throw new \LogicException('A validated extension deadline is required.')),
            JobCommand::Close => $this->close->handle($job, $actor),
            JobCommand::Archive => $this->archive->handle($job, $actor),
        };
    }
}
