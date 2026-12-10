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

    public function handle(User $actor, array $data): array
    {
        DB::transaction(function () use ($actor, $data) {
            $previous = array_intersect_key(PlatformSetting::resolved(), $data);

            foreach ($data as $key => $value) {
                PlatformSetting::set($key, $value, $actor);
            }

            $this->audit->record('platform.settings_updated', null, ['before' => $previous, 'after' => $data]);
        }, 3);

        Cache::forget(PlatformSetting::CACHE_KEY);

        return PlatformSetting::resolved();
    }
}
