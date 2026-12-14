<?php

namespace App\Services\Jobs;

use Generator;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class NvaFeed
{
    private const API = 'https://data.gov.lv/dati/api/3/action/';

    private const RESOURCE = '7f68f6fc-a0f9-4c31-b43c-770e97a06fda';

    private const SIZE = 250;

    /** @return Generator<int, array<string, mixed>> */
    public function rows(): Generator
    {
        $revision = $this->revision();
        $total = null;
        $last = 0;
        for ($offset = 0; $total === null || $offset < $total; $offset += self::SIZE) {
            $page = $this->request('datastore_search', ['resource_id' => self::RESOURCE,
                'limit' => self::SIZE, 'offset' => $offset, 'sort' => '_id asc']);
            $total ??= $page['total'] ?? null;
            $rows = $page['records'] ?? null;
            if (($page['resource_id'] ?? null) !== self::RESOURCE || ! is_int($total) || $total < 1
                || ($page['total'] ?? null) !== $total || ($page['total_was_estimated'] ?? true) !== false
                || ! is_array($rows) || count($rows) !== min(self::SIZE, $total - $offset)) {
                throw new RuntimeException('nva_incomplete_page');
            }
            foreach ($rows as $row) {
                if (! is_int($row['_id'] ?? null) || $row['_id'] <= $last
                    || ! preg_match('~^https://cvvp\.nva\.gov\.lv/\#/pub/vakances/([0-9]{1,32})$~D', $row['Vakances_paplasinats_apraksts'] ?? '', $match)
                    || ! preg_match('/^\d{1,20}-\d{1,20}$/D', $row['Vakances_Nr'] ?? '')) {
                    throw new RuntimeException('nva_invalid_record');
                }
                $last = $row['_id'];
                yield [
                    'number' => $row['Vakances_Nr'], 'original_id' => $match[1], 'title' => $row['Vakances_nosaukums'],
                    'location' => $row['Vieta'], 'category' => $row['Vakances_kategorija'], 'employer' => null,
                    'pay_min' => $row['Alga_no'], 'pay_max' => $row['Alga_lidz'],
                    'facts' => ExternalVacancyFacts::extract('LV', $row),
                    'published_on' => $row['Aktualizacijas_datums'], 'expires_on' => $row['Pieteiksanas_termins'],
                ];
            }
        }
        if ($revision !== $this->revision()) {
            throw new RuntimeException('nva_feed_changed');
        }
    }

    private function revision(): string
    {
        $info = $this->request('resource_show', ['id' => self::RESOURCE]);
        if (($info['datastore_active'] ?? false) !== true || empty($info['last_modified'])) {
            throw new RuntimeException('nva_unavailable');
        }

        return $info['last_modified'];
    }

    /** @param array<string,string|int> $params
     * @return array<string,mixed> */
    private function request(string $action, array $params): array
    {
        $response = Http::acceptJson()->withoutRedirecting()->connectTimeout(8)->timeout(25)
            ->get(self::API.$action, $params);
        if (! $response->ok() || $response->json('success') !== true || ! is_array($response->json('result'))) {
            throw new RuntimeException('nva_invalid_response');
        }

        return $response->json('result');
    }
}
