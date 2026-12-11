<?php

namespace App\Actions\Settings\Datasets;

use App\Models\Settings\PlatformSetting;

final readonly class SettingsDatasetPlan
{
    public const CODE = 'settings';

    public string $revision;

    /** @param array<string, mixed> $missingDefaults */
    public function __construct(public int $expected, public array $missingDefaults)
    {
        $this->revision = PlatformSetting::revision(['dataset' => self::CODE, 'missing' => $missingDefaults]);
    }

    /** @return list<string> */
    public function missing(): array
    {
        return array_keys($this->missingDefaults);
    }
}
