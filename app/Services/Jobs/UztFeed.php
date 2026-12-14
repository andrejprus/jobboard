<?php

declare(strict_types=1);

namespace App\Services\Jobs;

use Generator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use JsonException;
use RuntimeException;
use stdClass;

/** UŽT dataset 2894. Only the listed public fields may reach the importer. */
final class UztFeed
{
    private const SOURCE = 'https://get.data.gov.lt/datasets/gov/uzt/ldv/Vieta?ar_aktuali_siandien=%221%22&';

    private const SAMPLE = [
        'darbo_vietos_id', 'profesijos_pareigybes_pav', 'darbdavys', 'darbo_vietos_sav_pav', 'galioja_iki',
    ];

    private const AMOUNTS = ['prelim_darbo_uzmokestis', 'vid_darbo_uzmokestis', 'maks_darbo_uzmokestis'];

    private const CONDITIONS = [
        'kontrakto_tipas', 'darbo_vietu_skaicius', 'reik_darbo_patirtis', 'reik_gebejimai', 'reik_issilavinimo_pav',
        'reik_kompetencijos_lt', 'ar_apgyvendina', 'ar_apmoka_keliones', 'ar_maitina',
    ];

    private const COLUMNS = [
        '_id', ...self::SAMPLE, 'galioja_nuo', 'ikelimo_data', 'profesijos_kodas', 'darbo_aprasymas_lt',
        ...self::AMOUNTS, 'valiuta', 'ar_aktuali_siandien', 'statusas', 'ar_uzpildyta',
    ];

    private const PAGE_SIZE = 200;

    private const MAX_PAGE_BYTES = 8 * 1024 * 1024;

    private const TIMEOUT = 30;

    public function probe(): int
    {
        $rows = $this->request('select('.implode(',', self::SAMPLE).')&limit(10)');
        if (count($rows) !== 10) {
            throw new RuntimeException('uzt_feed_incomplete_probe');
        }
        foreach ($rows as $row) {
            $this->validate($row, self::SAMPLE);
        }
        if (count(array_unique(array_column($rows, 'darbo_vietos_id'))) !== count($rows)) {
            throw new RuntimeException('uzt_feed_repeated_record');
        }

        return count($rows);
    }

    /**
     * With an explicit projection this source returns _data without a next cursor.
     * Only a fully exhausted generator confirms that reconciliation is safe.
     *
     * @return Generator<int, array<string, string|int|float|null>>
     */
    public function rows(): Generator
    {
        $total = $this->total();
        $projection = 'select('.implode(',', [...self::COLUMNS, ...self::CONDITIONS]).')&sort(_id)&limit('.self::PAGE_SIZE.')';
        $previous = null;
        for ($offset = 0; $offset < $total; $offset += self::PAGE_SIZE) {
            $rows = $this->request($projection.'&offset('.$offset.')');
            if (count($rows) !== min(self::PAGE_SIZE, $total - $offset)) {
                throw new RuntimeException('uzt_feed_incomplete_page');
            }
            foreach ($rows as $row) {
                $this->validate($row, self::COLUMNS, self::CONDITIONS);
                if (! Str::isUuid($row['_id'] ?? '') || $row['ar_aktuali_siandien'] !== '1') {
                    throw new RuntimeException('uzt_feed_invalid_record');
                }
                if ($previous !== null && strcmp($previous, $row['_id']) >= 0) {
                    throw new RuntimeException('uzt_feed_repeated_record');
                }
                $previous = $row['_id'];
            }
            foreach ($rows as $row) {
                yield $row;
            }
        }
        if ($this->total() !== $total) {
            throw new RuntimeException('uzt_feed_changed');
        }
    }

    private function total(): int
    {
        $rows = $this->request('count()');
        $count = $rows[0]['count()'] ?? null;
        if (count($rows) !== 1 || ! is_int($count) || $count < 1) {
            throw new RuntimeException('uzt_feed_invalid_total');
        }

        return $count;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<string>  $columns
     * @param  list<string>  $optional
     */
    private function validate(array $row, array $columns, array $optional = []): void
    {
        $keys = array_keys($row);
        if (array_diff($columns, $keys) || array_diff($keys, $columns, $optional)) {
            throw new RuntimeException('uzt_feed_invalid_columns');
        }
        foreach ($row as $key => $value) {
            if (in_array($key, $optional, true)) {
                if ($value !== null && ! match ($key) {
                    'darbo_vietu_skaicius', 'reik_darbo_patirtis' => is_int($value),
                    'ar_apgyvendina', 'ar_apmoka_keliones', 'ar_maitina' => in_array($value, ['0', '1', 0, 1], true),
                    default => is_string($value),
                }) {
                    throw new RuntimeException('uzt_feed_invalid_field');
                }

                continue;
            }
            if (in_array($key, self::AMOUNTS, true)) {
                if ($value !== null && ! (is_int($value) || (is_float($value) && is_finite($value)))) {
                    throw new RuntimeException('uzt_feed_invalid_amount');
                }

                continue;
            }
            if ($value === null && in_array($key, ['profesijos_pareigybes_pav', 'darbo_vietos_sav_pav', 'profesijos_kodas'], true)) {
                continue;
            }
            if (! is_string($value) || trim($value) === '') {
                throw new RuntimeException('uzt_feed_invalid_field');
            }
            if (in_array($key, ['galioja_nuo', 'galioja_iki', 'ikelimo_data'], true)
                && (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $date)
                    || ! checkdate((int) $date[2], (int) $date[3], (int) $date[1]))) {
                throw new RuntimeException('uzt_feed_invalid_date');
            }
        }
    }

    /** @return list<array<string, mixed>> */
    private function request(string $query): array
    {
        $started = hrtime(true);
        try {
            $response = Http::acceptJson()->withoutRedirecting()->connectTimeout(8)->timeout(self::TIMEOUT)
                ->withOptions(['stream' => true, 'read_timeout' => 15])
                ->get(self::SOURCE.$query);
        } catch (ConnectionException) {
            throw new RuntimeException('uzt_feed_unavailable');
        }

        try {
            if (! $response->ok() || strtolower(trim(explode(';', $response->header('Content-Type'))[0])) !== 'application/json') {
                throw new RuntimeException('uzt_feed_invalid_response');
            }
            $data = json_decode($this->read($response, $started), depth: 8, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new RuntimeException('uzt_feed_invalid_json');
        } finally {
            $response->close();
        }

        if (! is_array($data->_data ?? null) || isset($data->errors) || isset($data->_errors)
            || array_any($data->_data, static fn ($row): bool => ! $row instanceof stdClass)) {
            throw new RuntimeException('uzt_feed_invalid_payload');
        }

        return array_map(static fn (stdClass $row): array => (array) $row, $data->_data);
    }

    private function read(Response $response, int $started): string
    {
        $stream = $response->toPsrResponse()->getBody();
        $body = '';
        do {
            try {
                $part = $stream->read(65536);
            } catch (RuntimeException) {
                throw new RuntimeException('uzt_feed_interrupted');
            }
            $finished = $stream->eof();
            if (($part === '' && ! $finished) || hrtime(true) - $started > self::TIMEOUT * 1_000_000_000) {
                throw new RuntimeException('uzt_feed_interrupted');
            }
            $body .= $part;
            if (strlen($body) > self::MAX_PAGE_BYTES) {
                throw new RuntimeException('uzt_feed_page_too_large');
            }
        } while (! $finished);
        $length = $response->header('Content-Length');
        if ($length !== '' && $length !== (string) strlen($body)) {
            throw new RuntimeException('uzt_feed_interrupted');
        }

        return $body;
    }
}
