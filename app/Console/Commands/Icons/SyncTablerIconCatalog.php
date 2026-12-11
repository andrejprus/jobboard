<?php

namespace App\Console\Commands\Icons;

use App\Actions\Icons\SyncTablerIcons;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'icons:sync', description: 'Import the shipped Tabler catalog into the Eloquent registry')]
final class SyncTablerIconCatalog extends Command
{
    protected $name = 'icons:sync';

    protected function getOptions(): array
    {
        return [new InputOption('force', null, InputOption::VALUE_NONE, __('console.icons_sync.force'))];
    }

    public function handle(SyncTablerIcons $sync): int
    {
        if ($this->laravel->environment('production') && ! $this->option('force')) {
            $this->error(__('console.icons_sync.requires_force'));

            return self::FAILURE;
        }

        $changes = $sync();
        $this->info(__('console.icons_sync.synced', ['count' => $changes]));

        return self::SUCCESS;
    }
}
