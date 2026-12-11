<?php

namespace App\Services\Seo\Indexing;

use App\Actions\Seo\Indexing\QueueJobIndexing;
use App\Enums\Seo\IndexingStatus;
use App\Models\Seo\IndexingAttempt;
use App\Models\Seo\IndexingRequest;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;

final readonly class IndexingOutbox
{
    private const PACIFIC = 'America/Los_Angeles';

    private const LEASE_SECONDS = 120;

    private const QUOTA_ERRORS = ['google_rate_limited', 'google_daily_quota'];

    public function __construct(private QueueJobIndexing $queue, private GoogleIndexingClient $client) {}

    public function paginate(int $pageSize, int $page, ?IndexingStatus $status = null): LengthAwarePaginator
    {
        return IndexingRequest::query()
            ->when($status !== null, fn (Builder $query) => $query->where('status', $status))
            ->latest('id')->paginate(max(1, min(100, $pageSize)), page: max(1, $page))
            ->appends(array_filter(['status' => $status?->value]));
    }

    /** @return array{enabled: bool, configured: bool, counts: array<string, int>, daily_limit: int, daily_used: int, minute_limit: int, minute_used: int} */
    public function status(): array
    {
        return [
            'enabled' => (bool) config('seo-indexing.enabled'),
            'configured' => QueueJobIndexing::captures() && $this->client->configured(),
            'counts' => array_combine(
                array_column(IndexingStatus::cases(), 'value'),
                array_map(static fn (IndexingStatus $status): int => IndexingRequest::query()->where('status', $status)->count(), IndexingStatus::cases()),
            ),
            'daily_limit' => $this->dailyLimit(), 'daily_used' => $this->usedSince($this->startOfPacificDay()),
            'minute_limit' => $this->minuteLimit(), 'minute_used' => $this->usedSince(now()->subMinute()),
        ];
    }

    /** @return array{claimed: int, sent: int, scheduled: int, failed: int, skipped: int, reason: ?string} */
    public function process(int $limit = 20): array
    {
        $result = ['claimed' => 0, 'sent' => 0, 'scheduled' => 0, 'failed' => 0, 'skipped' => 0, 'reason' => null];
        $limit = max(1, min(100, $limit));
        if (QueueJobIndexing::captures()) {
            $this->queue->reconcileDue($limit * 5);
        }
        if (! config('seo-indexing.enabled') || ! QueueJobIndexing::captures() || ! $this->client->configured()) {
            $result['reason'] = config('seo-indexing.enabled') ? 'not_configured' : 'disabled';

            return $result;
        }

        for ($count = 0; $count < $limit; $count++) {
            [$request, $reservation, $reason] = $this->claim();
            if ($request === null) {
                $result['reason'] = $reason;
                break;
            }
            $result['claimed']++;

            if (! $this->queue->refreshClaim($request)) {
                $this->finalizeSkipped($request, $reservation);
                $result['skipped']++;

                continue;
            }

            $delivery = $this->client->notify($request->url, $request->type);
            $outcome = $this->finish($request, $delivery);
            $result[$outcome]++;
            if (in_array($delivery->error, self::QUOTA_ERRORS, true)) {
                $result['reason'] = $delivery->error;
                break;
            }
        }

        return $result;
    }

    public function retry(?int $id = null): int
    {
        return IndexingRequest::query()->where('status', IndexingStatus::Failed)->whereNewerRequest(false)
            ->where(fn (Builder $retryable) => $retryable->whereNull('error_code')->orWhereNotIn('error_code', self::QUOTA_ERRORS)
                ->orWhere('available_at', '<=', now()))
            ->when($id !== null, fn (Builder $query) => $query->whereKey($id))->update([
                'status' => IndexingStatus::Pending, 'available_at' => now(), 'attempts' => 0,
            ]);
    }

    /** @return array{?IndexingRequest, ?int, ?string} */
    private function claim(): array
    {
        return (new IndexingRequest)->getConnection()->transaction(function (): array {
            $this->recoverExpiredClaims();
            $pending = IndexingRequest::query()->where('status', IndexingStatus::Pending)->where('available_at', '<=', now())
                ->whereNewerRequest(false)->withoutLiveClaim()->orderBy('available_at')->orderBy('id')->first();
            if ($pending === null) {
                return [null, null, null];
            }
            if (IndexingRequest::query()->whereIn('error_code', self::QUOTA_ERRORS)->where('available_at', '>', now())->exists()) {
                return [null, null, 'provider_quota'];
            }
            if ($this->usedSince($this->startOfPacificDay()) >= $this->dailyLimit()) {
                return [null, null, 'daily_quota'];
            }
            if ($this->usedSince(now()->subMinute()) >= $this->minuteLimit()) {
                return [null, null, 'minute_quota'];
            }

            $pending->update([
                'status' => IndexingStatus::Processing, 'attempts' => $pending->attempts + 1,
                'lease_token' => (string) Str::uuid(), 'lease_until' => now()->addSeconds(self::LEASE_SECONDS),
            ]);
            $reservation = IndexingAttempt::query()->create(['indexing_request_id' => $pending->id, 'claimed_at' => now()]);

            return [$pending, (int) $reservation->id, null];
        }, attempts: 5);
    }

    private function recoverExpiredClaims(): void
    {
        $expired = IndexingRequest::query()->where('status', IndexingStatus::Processing)->where('lease_until', '<=', now());
        (clone $expired)->whereNewerRequest()
            ->update(['status' => IndexingStatus::Superseded, 'lease_token' => null, 'lease_until' => null]);
        (clone $expired)->where('attempts', '>=', $this->maxAttempts())->update([
            'status' => IndexingStatus::Failed, 'lease_token' => null, 'lease_until' => null, 'error_code' => 'lease_expired',
        ]);
        $expired->update([
            'status' => IndexingStatus::Pending, 'lease_token' => null, 'lease_until' => null, 'error_code' => 'lease_expired',
        ]);
    }

    private function finish(IndexingRequest $request, IndexingDelivery $delivery): string
    {
        return $request->getConnection()->transaction(function () use ($request, $delivery): string {
            if ($delivery->error === null) {
                $status = IndexingStatus::Sent;
            } elseif (! IndexingRequest::query()->whereKey($request->id)->whereNewerRequest(false)->exists()) {
                $status = IndexingStatus::Superseded;
            } else {
                $status = $delivery->retryable && $request->attempts < $this->maxAttempts() ? IndexingStatus::Pending : IndexingStatus::Failed;
            }
            $retry = now()->addSeconds(min(3600, 30 * (2 ** min(8, $request->attempts - 1))));
            if ($delivery->retryAt?->greaterThan($retry)) {
                $retry = $delivery->retryAt->copy()->setTimezone(config('app.timezone'));
            }

            $changed = $this->lease($request)->update([
                'status' => $status, 'last_http_status' => $delivery->httpStatus, 'error_code' => $delivery->error,
                'available_at' => $status === IndexingStatus::Pending || in_array($delivery->error, self::QUOTA_ERRORS, true)
                    ? $retry : $request->available_at,
                'sent_at' => $status === IndexingStatus::Sent ? now() : null,
                'lease_token' => null, 'lease_until' => null,
            ]);
            if ($changed !== 1) {
                return 'skipped';
            }

            return match ($status) {
                IndexingStatus::Sent => 'sent', IndexingStatus::Pending => 'scheduled',
                IndexingStatus::Failed => 'failed', default => 'skipped',
            };
        }, attempts: 5);
    }

    private function finalizeSkipped(IndexingRequest $request, ?int $reservation): void
    {
        $request->getConnection()->transaction(function () use ($request, $reservation): void {
            $changed = $this->lease($request)->update([
                'status' => IndexingStatus::Superseded, 'lease_until' => null, 'lease_token' => null, 'error_code' => 'url_state_changed',
            ]);
            if ($changed === 1 && $reservation !== null) {
                IndexingAttempt::query()->whereKey($reservation)->delete();
            }
        }, attempts: 5);
    }

    private function lease(IndexingRequest $request): Builder
    {
        return IndexingRequest::query()->whereKey($request->id)->where('status', IndexingStatus::Processing)
            ->where('lease_token', $request->lease_token);
    }

    private function usedSince(CarbonInterface $from): int
    {
        return IndexingAttempt::query()->where('claimed_at', '>=', $from)->count();
    }

    private function startOfPacificDay(): CarbonInterface
    {
        return now(self::PACIFIC)->startOfDay()->setTimezone(config('app.timezone'));
    }

    private function dailyLimit(): int
    {
        return max(0, (int) config('seo-indexing.daily_limit'));
    }

    private function minuteLimit(): int
    {
        return max(0, (int) config('seo-indexing.minute_limit'));
    }

    private function maxAttempts(): int
    {
        return max(1, (int) config('seo-indexing.max_attempts'));
    }
}
