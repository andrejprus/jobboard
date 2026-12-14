<?php

namespace App\Console\Commands\Candidates;

use App\Actions\Candidates\DeliverSavedSearchUpdates;
use App\Queries\Candidates\SavedSearchUpdates;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Isolatable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'jobboard:search-digests')]
final class SearchDigestCommand extends Command implements Isolatable
{
    protected $name = 'jobboard:search-digests';

    protected $isolated = true;

    protected function configureDefaults(): void
    {
        $this->setDescription(__('console.digests.description'));
    }

    protected function getOptions(): array
    {
        return [
            new InputOption('dry-run', null, InputOption::VALUE_NONE, __('console.digests.preview')),
            new InputOption('send', null, InputOption::VALUE_NONE, __('console.digests.send')),
        ];
    }

    public function handle(SavedSearchUpdates $updates, DeliverSavedSearchUpdates $delivery): int
    {
        $send = (bool) $this->option('send');
        if ($send && $this->option('dry-run')) {
            $this->error(__('console.digests.preview'));

            return self::INVALID;
        }

        $until = CarbonImmutable::now()->startOfSecond();
        $counts = ['in_app' => 0, 'email' => 0];
        foreach ($updates->recipients()->lazyById(50) as $recipient) {
            $contexts = $recipient->isEmployer() ? $updates->companies($recipient)->lazyById(50) : [null];
            foreach ($contexts as $context) {
                $delivered = $delivery->run($recipient, $context, $until, $send);
                $counts['in_app'] += $delivered['in_app'];
                $counts['email'] += $delivered['email'];
            }
        }
        $this->line(json_encode(['dry_run' => ! $send, ...$counts], JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
