<?php

namespace App\Console\Commands\Localization;

use App\Models\Localization\ManagedLocale;
use App\Services\Localization\EnumTranslationRegistry;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Symfony\Component\Console\Input\InputOption;

final class EnumTranslationCheckCommand extends Command
{
    protected $name = 'enums:check';

    protected $aliases = ['enums:translations'];

    protected function configureDefaults(): void
    {
        $this->setDescription(__('console.enum_check.description'));
    }

    /** @return list<InputOption> */
    protected function getOptions(): array
    {
        return [
            new InputOption('active', null, InputOption::VALUE_NONE, __('console.enum_check.active')),
            new InputOption('json', null, InputOption::VALUE_NONE, __('console.machine_json')),
        ];
    }

    public function handle(EnumTranslationRegistry $registry, ManagedLanguage $languages): int
    {
        $unclassified = $registry->unclassified();
        $missing = $registry->missingInstalledLabels();
        $stale = $registry->staleInstalledLabels();

        if ($this->option('active')) {
            $codes = ManagedLocale::query()->where('active', true)->orderBy('code')->pluck('code')->all();
            $keys = array_keys($registry->keys());
            $overrides = $languages->publicOverrides($codes);
            foreach ($codes as $code) {
                $file = lang_path($code.'/enums.php');
                $installed = is_file($file) ? Arr::dot(['enums' => require $file]) : [];
                $entries = array_replace($installed, EnumTranslationRegistry::canonicalizeLegacyOverrides($overrides->get($code, [])));
                $missing[$code] = [
                    ...array_values(array_diff($missing[$code] ?? [], $keys)),
                    ...array_filter($keys, fn (string $key): bool => ! $registry->hasLabel($entries[$key] ?? null)),
                ];
                if ($missing[$code] === []) {
                    unset($missing[$code]);
                }
            }
        }

        if ($this->option('json')) {
            $this->line(json_encode(compact('missing', 'stale', 'unclassified'), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
        } else {
            foreach ($unclassified as $class) {
                $this->error(__('console.enums.unclassified', ['class' => $class]));
            }
            foreach ($missing as $locale => $keys) {
                foreach ($keys as $key) {
                    $this->error(__('console.enums.missing', ['locale' => $locale, 'key' => $key]));
                }
            }
            foreach ($stale as $locale => $keys) {
                foreach ($keys as $key) {
                    $this->warn(__('console.enums.historical', ['locale' => $locale, 'key' => $key]));
                }
            }
        }

        if ($missing !== [] || $unclassified !== []) {
            return self::FAILURE;
        }

        if (! $this->option('json')) {
            $this->info(__('console.enums.verified'));
        }

        return self::SUCCESS;
    }
}
