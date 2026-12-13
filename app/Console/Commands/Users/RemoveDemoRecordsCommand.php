<?php

namespace App\Console\Commands\Users;

use App\Actions\Users\RemoveDemoRecords;
use DomainException;
use Illuminate\Console\Command;

final class RemoveDemoRecordsCommand extends Command
{
    protected $signature = 'users:remove-demo-records {--dry-run} {--apply} {--confirm=}';

    protected function configureDefaults(): void
    {
        $this->setDescription(__('console.demo_review.description'));
    }

    public function handle(RemoveDemoRecords $action): int
    {
        $apply = $this->option('apply');
        $confirmation = $this->option('confirm');
        if (($apply && ($this->option('dry-run') || ! is_string($confirmation) || ! preg_match('/^[a-f0-9]{64}$/D', $confirmation)))
            || (! $apply && $confirmation !== null)) {
            $this->error(__('console.demo_review.confirm'));

            return self::INVALID;
        }

        try {
            $report = $action->handle($apply ? $confirmation : null);
        } catch (DomainException $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }
        $this->line(json_encode($report, JSON_THROW_ON_ERROR));

        return $report['blocked'] ? self::FAILURE : self::SUCCESS;
    }
}
