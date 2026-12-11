<?php

namespace App\Actions\Settings\Datasets;

use App\Exceptions\ApiProblem;
use App\Models\Settings\PlatformSetting;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class SyncSystemDataset
{
    public function __construct(private readonly PreviewSystemDataset $preview, private readonly AuditLogger $audit) {}

    /** @return array{plan: SettingsDatasetPlan, inserted: list<string>} */
    public function handle(string $revision): array
    {
        return DB::transaction(function () use ($revision): array {
            $plan = $this->preview->handle();
            ApiProblem::unless(hash_equals($plan->revision, $revision), 409, 'platform_datasets.conflict');

            $missing = $plan->missing();
            if ($missing === []) {
                return ['plan' => $plan, 'inserted' => []];
            }

            PlatformSetting::installDefaults($plan->missingDefaults);
            $current = $this->preview->handle();
            if ($current->missingDefaults !== []) {
                throw new RuntimeException('The platform settings dataset could not be installed in full.');
            }

            $this->audit->record('platform.system_dataset_synced', null, ['dataset' => SettingsDatasetPlan::CODE, 'inserted' => $missing]);
            DB::afterCommit(static fn () => Cache::forget(PlatformSetting::CACHE_KEY));

            return ['plan' => $current, 'inserted' => $missing];
        }, 3);
    }
}
