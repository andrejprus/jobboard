<?php

namespace App\Console\Commands\Localization;

use App\Services\Localization\ManagedLanguage;
use App\Services\TranslationManagement\TranslationCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class TranslationCoverageCommand extends Command
{
    protected $signature = 'translations:coverage {--locale= : Restrict to one registered locale} {--missing : List missing keys}';

    protected $aliases = ['translations:missing'];

    protected $description = 'Measure direct translation coverage using installed files and published SQLite overrides';

    public function handle(TranslationCatalog $catalog, ManagedLanguage $languages): int
    {
        $selected = $this->option('locale');
        $codes = DB::table('managed_languages')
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

        return self::SUCCESS;
    }
}
