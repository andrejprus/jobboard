<?php

namespace App\Services\Seo\Indexing;

use App\Enums\Seo\IndexingType;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

final readonly class GoogleIndexingClient
{
    public const PUBLISH_URL = 'https://indexing.googleapis.com/v3/urlNotifications:publish';

    public const TOKEN_URL = GoogleServiceAccount::TOKEN_URL;

    private const SCOPE = 'https://www.googleapis.com/auth/indexing';

    public function __construct(private GoogleServiceAccount $account) {}

    public function configured(): bool
    {
        return $this->account->configured(config('seo-indexing.credentials_file'));
    }

    public function notify(string $url, IndexingType $type): IndexingDelivery
    {
        try {
            $path = config('seo-indexing.credentials_file');
            $token = $this->account->token(self::SCOPE, $path);
            if ($token instanceof IndexingDelivery) {
                return $token;
            }
            $response = Http::acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(8)->withOptions(['verify' => true])
                ->withToken($token)->post(self::PUBLISH_URL, ['url' => $url, 'type' => $type->value]);
            if ($response->status() === 200) {
                return new IndexingDelivery(200);
            }
            if ($response->status() === 401) {
                $this->account->forget(self::SCOPE, $path);

                return new IndexingDelivery(401, 'google_token_rejected', true);
            }

            return self::failure($response, 'google_publish_rejected');
        } catch (ConnectionException) {
            return new IndexingDelivery(null, 'google_transport_unavailable', true);
        }
    }

    public static function failure(Response $response, string $rejected): IndexingDelivery
    {
        $status = $response->status();
        $errors = $response->json('error.errors', []);
        $reasons = is_array($errors) ? array_column($errors, 'reason') : [];
        $retryAt = self::retryAt($response);
        if (in_array('dailyLimitExceeded', $reasons, true)) {
            return new IndexingDelivery($status, 'google_daily_quota', true, $retryAt ?? CarbonImmutable::tomorrow('America/Los_Angeles'));
        }

        $rateLimited = $status === 429 || array_intersect(['rateLimitExceeded', 'userRateLimitExceeded', 'quotaExceeded'], $reasons) !== [];
        $retryable = $rateLimited || $status === 408 || $status >= 500;

        return new IndexingDelivery($status, $rateLimited ? 'google_rate_limited' : $rejected, $retryable, $retryAt);
    }

    private static function retryAt(Response $response): ?CarbonInterface
    {
        $value = trim((string) $response->header('Retry-After'));
        if (preg_match('/\A\d{1,9}\z/', $value) === 1) {
            return CarbonImmutable::now()->addSeconds((int) $value);
        }
        if (preg_match('/\A[A-Za-z]{3}, \d{2} [A-Za-z]{3} \d{4} \d{2}:\d{2}:\d{2} GMT\z/', $value) !== 1) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat(DATE_RFC7231, $value, new DateTimeZone('UTC'));

        return $date === false ? null : CarbonImmutable::instance($date);
    }
}
