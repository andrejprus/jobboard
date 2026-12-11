<?php

namespace App\Console\Commands\Localization;

use App\Models\Localization\ManagedLocale;
use App\Services\Localization\ManagedLanguage;
use App\Services\TranslationManagement\TranslationCatalog;
use Illuminate\Console\Command;
use Symfony\Component\Console\Input\InputOption;

final class TranslationCoverageCommand extends Command
{
    protected $name = 'translations:coverage';

    protected $aliases = ['translations:missing'];

    protected function configureDefaults(): void
    {
        $this->setDescription(__('console.coverage.description'));
    }

    /** @return list<InputOption> */
    protected function getOptions(): array
    {
        return [
            new InputOption('locale', null, InputOption::VALUE_OPTIONAL, __('console.coverage.locale')),
            new InputOption('missing', null, InputOption::VALUE_NONE, __('console.coverage.missing')),
            new InputOption('strict', null, InputOption::VALUE_NONE, __('console.coverage.strict')),
        ];
    }

    public function handle(TranslationCatalog $catalog, ManagedLanguage $languages): int
    {
        $selected = $this->option('locale');
        $codes = ManagedLocale::query()
            ->when($selected, fn ($query) => $query->where('code', $selected), fn ($query) => $query->where('active', true))
            ->orderBy('code')->pluck('code');

        if ($codes->isEmpty()) {
            return self::FAILURE;
        }

        $definitions = $catalog->definitions();
        $published = $languages->publicOverrides($codes->all());
        $rows = [];
        foreach ($codes as $code) {
            $overrides = $selected === null ? $published->get($code, []) : $catalog->published($languages->latest($code));
            $direct = $overrides + $catalog->shipped($code);
            $missing = array_keys(array_diff_key($definitions, $direct));
            $rows[] = [
                'locale' => $code,
                'translated' => count($definitions) - count($missing),
                'total' => count($definitions),
                ...($this->option('missing') || $this->input->getFirstArgument() === 'translations:missing' ? ['missing' => $missing] : []),
            ];
        }

        $this->line(json_encode($rows, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        return $this->option('strict') && array_filter($rows, static fn (array $row): bool => $row['translated'] < $row['total'])
            ? self::FAILURE : self::SUCCESS;
    }
}
