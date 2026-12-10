<?php

namespace App\Console\Commands\Localization;

use App\Services\Localization\EnumTranslationRegistry;
use Illuminate\Console\Command;

final class EnumDiscoverCommand extends Command
{
    protected $signature = 'enums:discover';

    protected function configureDefaults(): void
    {
        $this->setDescription(__('enum_registry.discovery_help'));
    }

    public function handle(EnumTranslationRegistry $registry): int
    {
        $unclassified = $registry->unclassified();
        $this->line(json_encode([
            'groups' => $registry->catalog(),
            'technical' => array_map(static fn (string $key): string => __('enum_registry.technical.'.$key), $registry->technical()),
            'unclassified' => $unclassified,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

        return $unclassified === [] ? self::SUCCESS : self::FAILURE;
    }
}
