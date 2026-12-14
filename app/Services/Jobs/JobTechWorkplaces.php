<?php

namespace App\Services\Jobs;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** JobStream omits workplace_model. JobSearch exposes it by the same public ad ID. */
final class JobTechWorkplaces
{
    private const SOURCE = 'https://jobsearch.api.jobtechdev.se/search';

    private const MODELS = [
        'ZxwM_gtz_n61' => 'Arbete på plats',
        'Vbpe_rGe_vCW' => 'Hybridarbete',
        'L4T8_Z9y_DkN' => 'Distansarbete',
    ];

    /** @return array<int|string,string> */
    public function all(): array
    {
        $base = implode('&', array_map(static fn (string $code) => 'workplace-model='.$code, array_keys(self::MODELS)));
        $models = [];
        $cursor = null;
        $offset = 0;
        $started = hrtime(true);
        do {
            // published-before includes the boundary second. Advance past only the ties
            // already read there, keeping offset inside the API's search window.
            if ($offset > 2000 || hrtime(true) - $started > 220_000_000_000) {
                throw new RuntimeException('jobstream_workplace_window');
            }
            $params = ['limit' => 100, 'sort' => 'pubdate-desc', 'published-before' => $cursor, 'offset' => $offset];
            $response = Http::acceptJson()->withHeaders(['X-Fields' => 'hits{id,publication_date,workplace_model},total'])
                ->withoutRedirecting()->connectTimeout(6)->timeout(12)->get(self::SOURCE.'?'.$base.'&'.http_build_query($params));
            $total = $response->json('total.value');
            $rows = $response->json('hits');
            if (! $response->ok() || ! is_int($total) || ! is_array($rows) || $total < $offset
                || count($rows) !== min(100, $total - $offset)) {
                throw new RuntimeException('jobstream_workplace_incomplete');
            }
            $more = $offset + count($rows) < $total;
            foreach ($rows as $item) {
                $id = $item['id'] ?? null;
                $date = $item['publication_date'] ?? null;
                $model = self::MODELS[$item['workplace_model']['concept_id'] ?? ''] ?? null;
                if (! is_string($id) || ! ctype_digit($id) || isset($models[$id]) || ! $model
                    || ! is_string($date) || ! preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d$/D', $date)
                    || ($cursor && $date > $cursor)) {
                    throw new RuntimeException('jobstream_workplace_invalid');
                }
                $models[$id] = $model;
                $offset = $cursor === $date ? $offset + 1 : 1;
                $cursor = $date;
            }
        } while ($more);

        return $models;
    }
}
