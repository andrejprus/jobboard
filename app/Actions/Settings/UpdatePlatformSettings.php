<?php

namespace App\Actions\Settings;

use App\Models\Settings\PlatformSetting;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final class UpdatePlatformSettings
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(User $actor, array $data, ?string $revision = null): array
    {
        DB::transaction(function () use ($actor, $data, $revision) {
            $current = PlatformSetting::resolved(fresh: true);
            abort_if($revision !== null && $revision !== PlatformSetting::revision($current), 409, __('api_errors.conflict'));
            $previous = array_intersect_key($current, $data);
            foreach (['candidate_field_actions', 'job_field_actions'] as $key) {
                if (isset($data[$key])) {
                    $data[$key] = [...$current[$key], ...$data[$key]];
                }
            }

            foreach ($data as $key => $value) {
                PlatformSetting::set($key, $value, $actor);
            }

            $this->audit->record('platform.settings_updated', null, ['before' => $previous, 'after' => $data]);
        }, 3);

        Cache::forget(PlatformSetting::CACHE_KEY);

        return PlatformSetting::resolved();
    }
}
