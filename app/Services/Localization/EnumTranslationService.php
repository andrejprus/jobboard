<?php

namespace App\Services\Localization;

use BackedEnum;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Log;

final readonly class EnumTranslationService
{
    /** @var array<string, array<array{string, string}>> */
    private const array PRESENTATION = [
        'job_lifecycle' => [
            'active' => ['success', 'success'],
            'draft' => ['neutral', 'draft'],
            'paused' => ['warning', 'pause'],
            'closed' => ['neutral', 'archive'],
            'archived' => ['neutral', 'archive'],
            'expired' => ['warning', 'time'],
        ],
        'company_verification_status' => [
            'verified' => ['success', 'verification'],
            'pending' => ['warning', 'time'],
            'documents_requested' => ['warning', 'documents'],
            'rejected' => ['danger', 'error'],
        ],
        'translation_status' => [
            'missing' => ['warning', 'warning'],
            'draft' => ['neutral', 'draft'],
            'machine_translated' => ['info', 'languages'],
            'needs_review' => ['warning', 'time'],
            'approved' => ['success', 'success'],
            'published' => ['success', 'confirm'],
            'outdated' => ['warning', 'warning'],
            'rejected' => ['danger', 'error'],
        ],
        'candidate_application_status' => [
            'submitted' => ['info', 'send'],
            'reviewing' => ['info', 'search'],
            'shortlisted' => ['info', 'tasks'],
            'interview' => ['info', 'interview'],
            'offer' => ['info', 'documents'],
            'hired' => ['success', 'success'],
            'rejected' => ['danger', 'error'],
            'withdrawn' => ['neutral', 'archive'],
            'closed' => ['neutral', 'archive'],
        ],
    ];

    public function __construct(private EnumTranslationRegistry $registry) {}

    public function translationKey(BackedEnum $case): string
    {
        return $this->registry->translationKey($case);
    }

    public function label(BackedEnum $case, ?string $locale = null): string
    {
        $key = $this->translationKey($case);
        $label = Lang::get($key, [], $locale);
        if (is_string($label) && $label !== $key && trim($label) !== '') {
            return $label;
        }

        once(static function () use ($key, $locale): bool {
            Log::notice('Missing enum label', ['translation_key' => $key, 'locale' => $locale ?? app()->getLocale()]);

            return true;
        });

        return (string) $case->value;
    }

    public function descriptionKey(BackedEnum $case): string
    {
        return substr($this->translationKey($case), 0, -strlen('label')).'description';
    }

    public function description(BackedEnum $case, ?string $locale = null): ?string
    {
        $key = $this->descriptionKey($case);
        $description = Lang::get($key, [], $locale);

        return is_string($description) && $description !== $key && trim($description) !== '' ? $description : null;
    }

    public function color(BackedEnum $case): string
    {
        return self::PRESENTATION[$this->registry->groupFor($case)][$case->value][0] ?? 'neutral';
    }

    public function icon(BackedEnum $case): ?string
    {
        return self::PRESENTATION[$this->registry->groupFor($case)][$case->value][1] ?? null;
    }

    /** @return list<string|int> */
    public function values(string $group): array
    {
        return array_column($this->registry->cases($group), 'value');
    }

    /** @return list<array{value: string|int, label: string, translation_key: string, description: ?string, color: string, icon: ?string}> */
    public function localizedOptions(string $group, ?string $locale = null): array
    {
        return array_map(fn (BackedEnum $case): array => [
            'value' => $case->value,
            'label' => $this->label($case, $locale),
            'translation_key' => $this->translationKey($case),
            'description' => $this->description($case, $locale),
            'color' => $this->color($case),
            'icon' => $this->icon($case),
        ], $this->registry->cases($group));
    }
}
