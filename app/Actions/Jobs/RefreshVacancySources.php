<?php

namespace App\Actions\Jobs;

use App\Enums\Jobs\PartnerFeed;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Throwable;

final readonly class RefreshVacancySources
{
    public function __construct(private ImportUztVacancies $uzt, private ImportPartnerVacancies $partners) {}

    /** @return array<string,array<string,int|string>>|null */
    public function handle(): ?array
    {
        $lock = Cache::lock('jobs:sources:refresh', 1200);
        if (! $lock->get()) {
            return null;
        }
        try {
            $result = [];
            $hour = now('UTC')->format('YmdH');
            // A retry only repeats failed sources. Never reuse a result across UTC hours.
            foreach (['LT', PartnerFeed::Nva->value, PartnerFeed::JobStream->value] as $country) {
                $key = "jobs:sources:v2:{$country}:{$hour}";
                try {
                    $result[$country] = Cache::remember($key, 7200, function () use ($country) {
                        $stats = $country === 'LT' ? $this->uzt->handle() : $this->partners->handle(PartnerFeed::from($country));

                        return ['status' => 'ok', 'read' => $stats['read'], 'selected' => $stats['selected'],
                            'hidden' => $stats['hidden'], 'completed_at' => now()->toIso8601String()];
                    });
                } catch (Throwable $error) {
                    $code = preg_match('/^(uzt|jobstream|nva|partner)_[a-z_]+$/D', $error->getMessage())
                        ? $error->getMessage() : ($error instanceof LockTimeoutException ? 'busy' : 'source_failed');
                    logger()->warning('vacancy_refresh_failed', ['country' => $country, 'code' => $code, 'type' => class_basename($error)]);
                    $result[$country] = ['status' => 'failed', 'code' => $code];
                }
            }

            return $result;
        } finally {
            $lock->release();
        }
    }
}
