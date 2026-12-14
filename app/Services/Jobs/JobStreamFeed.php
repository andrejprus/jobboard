<?php

namespace App\Services\Jobs;

use Closure;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class JobStreamFeed
{
    private const SOURCE = 'https://jobstream.api.jobtechdev.se/v2/snapshot';

    /**
     * @param  Closure(array<string, mixed>): void  $accept
     * @param  array<int|string,string>  $workplaces
     */
    public function read(Closure $accept, array $workplaces = []): void
    {
        // Use the HTTP client's transfer checks, including the terminating chunk. Never buffer the whole response.
        $pending = '';
        $received = 0;
        $write = function (string $bytes) use (&$pending, &$received, $accept, $workplaces): int {
            $received += strlen($bytes);
            $lines = explode("\n", $pending.$bytes);
            $pending = array_pop($lines);
            if (strlen($pending) > 2097152) {
                throw new RuntimeException('jobstream_oversize_record');
            }
            foreach ($lines as $line) {
                $accept($this->row($line, $workplaces));
            }

            return strlen($bytes);
        };
        $sink = FnStream::decorate(Utils::streamFor(''), ['write' => $write]);
        $response = Http::accept('application/jsonl')->withoutRedirecting()->connectTimeout(12)->timeout(480)
            ->withOptions(['sink' => $sink, 'decode_content' => true])->get(self::SOURCE);
        if (! $response->ok() || ! str_starts_with($response->header('Content-Type'), 'application/jsonl')) {
            throw new RuntimeException('jobstream_unavailable');
        }
        // Some HTTP transports supply a readable response body instead of calling the sink.
        if (! $received) {
            $body = $response->toPsrResponse()->getBody();
            if ($body->isSeekable()) {
                $body->rewind();
            }
            while (! $body->eof()) {
                $write($body->read(65536));
            }
        }
        if ($pending !== '') {
            $accept($this->row($pending, $workplaces));
        }
    }

    /**
     * @param  array<int|string,string>  $workplaces
     * @return array<string,mixed>
     */
    private function row(string $line, array $workplaces): array
    {
        $ad = json_decode($line, true, 64, JSON_THROW_ON_ERROR);
        $id = $ad['id'] ?? '';
        if (! is_string($id) || ! preg_match('/^\d{1,32}$/D', $id) || ($ad['removed'] ?? null) !== false) {
            throw new RuntimeException('jobstream_invalid_record');
        }

        if (isset($workplaces[$id])) {
            $ad['workplace_model']['label'] ??= $workplaces[$id];
        }
        $address = $ad['workplace_address'] ?? [];
        $city = trim((string) ($address['city'] ?? ''));
        $area = trim((string) ($address['municipality'] ?? '')) ?: trim((string) ($address['region'] ?? ''));
        $location = $city && mb_strtolower($city) !== mb_strtolower($area)
            ? implode(', ', array_filter([$city, $area]))
            : $area;

        return [
            'number' => $id, 'original_id' => $id, 'title' => $ad['headline'],
            'location' => $location ?: null,
            'category' => $ad['occupation']['label'] ?? null, 'employer' => $ad['employer']['name'] ?? null,
            'pay_min' => null, 'pay_max' => null,
            'facts' => ExternalVacancyFacts::extract('SE', $ad),
            'published_on' => $ad['publication_date'], 'expires_on' => $ad['application_deadline'],
        ];
    }
}
