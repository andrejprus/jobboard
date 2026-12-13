<?php

namespace App\Console\Commands\Jobs;

use App\Actions\Jobs\LinkPartnerVacancies;
use App\Enums\Jobs\PartnerFeed;
use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputOption;

#[AsCommand(name: 'jobboard:vacancies:link')]
final class LinkPartnerVacanciesCommand extends Command
{
    protected $name = 'jobboard:vacancies:link';

    protected function configureDefaults(): void
    {
        $this->setDescription(__('console.partner_link.description'));
    }

    protected function getOptions(): array
    {
        return [
            new InputOption('feed', null, InputOption::VALUE_REQUIRED, __('console.partner_link.feed')),
            new InputOption('dry-run', null, InputOption::VALUE_NONE, __('console.partner_link.preview')),
        ];
    }

    public function handle(LinkPartnerVacancies $link): int
    {
        $code = $this->option('feed');
        $feed = PartnerFeed::tryFrom(strtoupper((string) $code));
        if ($code !== null && $feed === null) {
            $this->error(__('console.partner_link.invalid'));

            return self::INVALID;
        }

        try {
            $report = $link->handle($feed, (bool) $this->option('dry-run'));
            $this->line(json_encode($report, JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (LockTimeoutException) {
            $this->error(__('console.partner_link.busy'));

            return self::FAILURE;
        }
    }
}
