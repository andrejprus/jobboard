<?php

namespace App\Services\TranslationManagement\Providers;

use App\Contracts\TranslationManagement\MachineTranslationProvider;
use App\Data\TranslationManagement\MachineTranslationBatch;
use App\Data\TranslationManagement\MachineTranslationResult;
use App\Data\TranslationManagement\TranslationKey;
use App\Enums\TranslationManagement\TranslationProvider;
use App\Enums\TranslationManagement\TranslationSource;
use App\Models\Users\User;

final readonly class MachineProviderManager
{
    public function __construct(private MemoryProvider $memory, private DeepLProvider $deepL) {}

    public function provider(TranslationProvider $provider): MachineTranslationProvider
    {
        return match ($provider) {
            TranslationProvider::Memory => $this->memory,
            TranslationProvider::DeepL => $this->deepL,
        };
    }

    /** @param array<string, TranslationKey> $definitions */
    public function translate(User $actor, TranslationProvider $provider, string $locale, array $definitions, int $budget): MachineTranslationBatch
    {
        $local = $this->memory->translate($actor, $locale, $definitions);
        if (! $provider->external()) {
            return $local;
        }

        $results = $local->results;
        $remote = [];
        foreach ($definitions as $key => $definition) {
            if ($results[$key]->text !== null) {
                continue;
            }
            if (str_contains($definition->sourceText, '|')) {
                $results[$key] = new MachineTranslationResult(null, TranslationSource::MachineTranslation, 'invalid_parameters');

                continue;
            }
            $length = mb_strlen($definition->sourceText);
            if ($length > $budget) {
                $results[$key] = new MachineTranslationResult(null, TranslationSource::MachineTranslation, 'budget_exceeded');

                continue;
            }
            $budget -= $length;
            $remote[$key] = $definition;
        }

        $batch = $this->deepL->translate($actor, $locale, $remote);

        return new MachineTranslationBatch($batch->results + $results, $batch->characters);
    }

    public static function chunkSize(): int
    {
        return max(1, min(25, (int) config('translation-providers.chunk_size')));
    }

    public static function chunkCharacters(): int
    {
        return max(100, min(12000, (int) config('translation-providers.max_chunk_characters')));
    }

    public static function taskCharacters(): int
    {
        return max(100, (int) config('translation-providers.max_task_characters'));
    }
}
