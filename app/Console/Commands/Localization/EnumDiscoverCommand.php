<?php

namespace App\Console\Commands\Localization;

use App\Services\Localization\EnumTranslationRegistry;
use Illuminate\Console\Command;

final class EnumDiscoverCommand extends Command
{
    protected $signature = 'enums:discover';

    protected $description = 'List designated enum translation groups and technical exclusions';

    public function handle(EnumTranslationRegistry $registry): int
    {
        $unclassified = $registry->unclassified();
        $this->line(json_encode([
            'groups' => $registry->catalog(),
            'technical' => $registry->technical(),
            'unclassified' => $unclassified,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        return $unclassified === [] ? self::SUCCESS : self::FAILURE;
    }
}
