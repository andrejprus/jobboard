<?php

namespace App\Console\Commands\Localization;

use App\Services\Localization\EnumTranslationRegistry;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class EnumTranslationCheckCommand extends Command
{
    protected $signature = 'enums:check {--active : Compare installed files and published overrides for active locales} {--json : Print machine-readable results}';

    protected $aliases = ['enums:translations'];

    protected $description = 'Audit enum translation coverage, stale keys and unclassified cases';

    public function handle(EnumTranslationRegistry $registry, ManagedLanguage $languages): int
    {
        $unclassified = $registry->unclassified();
        $missing = $registry->missingInstalledLabels();
        $stale = $registry->staleInstalledLabels();

        if ($this->option('active')) {
            $codes = DB::table('managed_languages')->where('active', true)->orderBy('code')->pluck('code')->all();
            $keys = array_keys($registry->keys());
            $overrides = $languages->publicOverrides($codes);
            foreach ($codes as $code) {
                $file = lang_path($code.'/enums.php');
                $installed = is_file($file) ? Arr::dot(['enums' => require $file]) : [];
                $entries = array_replace($installed, EnumTranslationRegistry::canonicalizeLegacyOverrides($overrides->get($code, [])));
                $missing[$code] = array_values(array_filter($keys, fn (string $key): bool => ! $registry->hasLabel($entries[$key] ?? null)));
                if ($missing[$code] === []) {
                    unset($missing[$code]);
                }
            }
        }

        if ($this->option('json')) {
            $this->line(json_encode(compact('missing', 'stale', 'unclassified'), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
        } else {
            foreach ($unclassified as $class) {
                $this->error('Unclassified enum: '.$class);
            }
            foreach ($missing as $locale => $keys) {
                foreach ($keys as $key) {
                    $this->error("{$locale}: missing {$key}");
                }
            }
            foreach ($stale as $locale => $keys) {
                foreach ($keys as $key) {
                    $this->warn("{$locale}: historical {$key}");
                }
            }
        }

        if ($missing !== [] || $unclassified !== []) {
            return self::FAILURE;
        }

        if (! $this->option('json')) {
            $this->info('Enum translations verified');
        }

        return self::SUCCESS;
    }
}
