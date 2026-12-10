<?php

namespace App\Services\Localization;

use BackedEnum;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Support\Facades\Log;

final readonly class EnumTranslationService
{
    public function __construct(
        private EnumTranslationRegistry $registry,
        private ManagedLanguage $languages,
    ) {}

    public function translationKey(BackedEnum $case): string
    {
        return $this->registry->translationKey($case);
    }

    public function label(BackedEnum $case, ?string $locale = null): string
    {
        return $this->resolveLabel($case, $this->translator($locale));
    }

    public function descriptionKey(BackedEnum $case): ?string
    {
        return $this->registry->descriptionKey($case);
    }

    public function description(BackedEnum $case, ?string $locale = null): ?string
    {
        return $this->resolveDescription($case, $this->translator($locale));
    }

    public function color(BackedEnum $case): string
    {
        return $this->registry->presentation($case)[0];
    }

    public function icon(BackedEnum $case): ?string
    {
        return $this->registry->presentation($case)[1];
    }

    /** @return list<string|int> */
    public function values(string $group): array
    {
        return array_column($this->registry->cases($group), 'value');
    }

    /** @return list<array{value: string|int, label: string, translation_key: string, description: ?string, color: string, icon: ?string}> */
    public function localizedOptions(string $group, ?string $locale = null): array
    {
        $translator = $this->translator($locale);

        return array_map(fn (BackedEnum $case): array => [
            'value' => $case->value,
            'label' => $this->resolveLabel($case, $translator),
            'translation_key' => $this->translationKey($case),
            'description' => $this->resolveDescription($case, $translator),
            'color' => $this->color($case),
            'icon' => $this->icon($case),
        ], $this->registry->cases($group));
    }

    private function translator(?string $locale): Translator
    {
        return $locale === null
            ? app(Translator::class)
            : $this->languages->translatorFor($locale);
    }

    private function resolveLabel(BackedEnum $case, Translator $translator): string
    {
        $key = $this->translationKey($case);
        $label = $translator->get($key);
        if (is_string($label) && $label !== $key && trim($label) !== '') {
            return $label;
        }

        $locale = $translator->getLocale();
        once(static function () use ($key, $locale): bool {
            Log::notice('Missing enum label', ['translation_key' => $key, 'locale' => $locale]);

            return true;
        });

        return (string) $case->value;
    }

    private function resolveDescription(BackedEnum $case, Translator $translator): ?string
    {
        $key = $this->descriptionKey($case);
        if ($key === null) {
            return null;
        }
        $description = $translator->get($key);

        return is_string($description) && $description !== $key && trim($description) !== '' ? $description : null;
    }
}
