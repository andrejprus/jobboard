<?php

namespace App\Services\TranslationManagement\Providers;

use App\Contracts\TranslationManagement\MachineTranslationProvider;
use App\Data\TranslationManagement\MachineTranslationBatch;
use App\Data\TranslationManagement\MachineTranslationResult;
use App\Enums\TranslationManagement\TranslationSource;
use App\Models\Users\User;
use App\Queries\TranslationManagement\TranslationMemoryQuery;

final readonly class MemoryProvider implements MachineTranslationProvider
{
    public function __construct(private TranslationMemoryQuery $memory) {}

    public function configured(): bool
    {
        return true;
    }

    public function supports(string $locale): bool
    {
        return true;
    }

    public function translate(User $actor, string $locale, array $definitions): MachineTranslationBatch
    {
        $results = [];
        $matches = [];
        foreach ($definitions as $key => $definition) {
            $signature = $definition->domain->value.':'.$definition->sourceHash();
            if (! array_key_exists($signature, $matches)) {
                $matches[$signature] = null;
                foreach ($this->memory->search($actor, $locale, $definition->sourceText, $definition->domain) as $match) {
                    if ($match['source_text'] === $definition->sourceText) {
                        $matches[$signature] = $match['target_text'];
                        break;
                    }
                }
            }

            $text = $matches[$signature];
            $results[$key] = new MachineTranslationResult(
                $text, TranslationSource::TranslationMemory, $text === null ? 'not_in_memory' : null,
            );
        }

        return new MachineTranslationBatch($results);
    }
}
