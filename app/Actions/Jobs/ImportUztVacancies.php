<?php

namespace App\Actions\Jobs;

use App\Enums\JobCategories\ReferenceKind;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\UztVacancy;
use App\Services\JobCategories\LpkCode;
use App\Services\Jobs\ExternalVacancyFacts;
use App\Services\Jobs\ExternalVacancyProjection;
use App\Services\Jobs\UztFeed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final class ImportUztVacancies
{
    public function __construct(private UztFeed $feed, private ExternalVacancyProjection $projection, private BackfillExternalVacancyFacts $archive) {}

    public function refreshIfDue(): void
    {
        $now = now(UztVacancy::ZONE);
        if ($now->format('H:i') < '06:20' || Cache::get('uzt:successful-day') === $now->toDateString()
            || ! Cache::add('uzt:attempt', true, 1800)) {
            return;
        }
        try {
            $this->handle();
        } catch (\Throwable $error) {
            logger()->warning('uzt_refresh_failed', ['type' => class_basename($error)]);
        }
    }

    /** @return array<string,int> */
    public function handle(bool $dryRun = false): array
    {
        return Cache::lock('uzt:import', 1800)->block(1, fn () => $this->read($dryRun));
    }

    /** @return array<string,int> */
    private function read(bool $dryRun): array
    {
        $today = now(UztVacancy::ZONE)->toDateString();
        $versions = [];
        $seen = 0;
        foreach ($this->feed->rows() as $row) {
            $seen++;
            $number = $row['darbo_vietos_id'];
            if (str_starts_with($number, 'VVA-')) {
                continue; // Voluntary activity records have no profession or municipality.
            }
            if (! preg_match('/^DV-\d{1,8}-\d{1,30}$/D', $number)) {
                throw new RuntimeException('uzt_invalid_number');
            }
            if ($row['ar_aktuali_siandien'] !== '1' || $row['galioja_iki'] < $today
                || $row['galioja_nuo'] > $today || $row['ikelimo_data'] > $today) {
                continue;
            }
            // Work out the current version before applying sector filters. Never revive a filled opening.
            $rank = [$row['ikelimo_data'], $row['galioja_nuo']];
            $candidate = $this->map($row);
            $current = $versions[$number] ?? null;
            if ($current === null || $rank > $current['rank']) {
                $versions[$number] = ['rank' => $rank, 'item' => $candidate, 'ambiguous' => false];
            } elseif ($rank === $current['rank'] && $candidate !== $current['item']) {
                $versions[$number]['ambiguous'] = true;
            }
        }
        $items = [];
        $ambiguous = 0;
        foreach ($versions as $version) {
            if ($version['ambiguous']) {
                $ambiguous++;
            } elseif ($version['item'] !== null) {
                $items[] = $version['item'];
            }
        }
        if (! $seen || ! $items) {
            throw new RuntimeException('uzt_empty_or_incompatible_feed');
        }
        $codes = array_values(array_unique(array_filter(array_column($items, 'lpk'))));
        $ids = ReferenceEntry::query()->fromLpk()->where('kind', ReferenceKind::Professions)
            ->where('active', true)->withoutInactiveAncestors()->whereIn('code', $codes)->pluck('id', 'code');
        foreach ($items as &$item) {
            $item['profession_id'] = $ids->get($item['lpk']);
            $item['facts'] = $this->projection->encode('LT', $item);
            if ($item['profession_id'] === null) {
                $item['lpk'] = null;
            }
        }
        unset($item);
        $stats = ['read' => $seen, 'ambiguous' => $ambiguous, 'selected' => count($items),
            'linked' => count(array_filter(array_column($items, 'profession_id')))];
        if ($dryRun) {
            return $stats;
        }
        $hidden = DB::transaction(function () use ($items) {
            foreach (array_chunk($items, 50) as $chunk) {
                UztVacancy::query()->upsert($chunk, ['number']);
            }

            $hidden = UztVacancy::query()->where('listed', true)
                ->whereNotIn('number', array_column($items, 'number'))->update(['listed' => false]);
            $this->archive->handle(null);
            // Bulk writes do not fire individual model events.
            UztVacancy::invalidateGeography();

            return $hidden;
        });
        Cache::put('uzt:successful-day', $today, now()->addDays(2));

        return $stats + ['hidden' => $hidden];
    }

    /** @param array<string,mixed> $row
     * @return array<string,mixed>|null */
    private function map(array $row): ?array
    {
        $code = (string) $row['profesijos_kodas'];
        $title = $this->plain($row['profesijos_pareigybes_pav']);
        $description = $this->plain($row['darbo_aprasymas_lt']);
        $employer = $this->plain($row['darbdavys']);
        $municipality = $this->plain($row['darbo_vietos_sav_pav']);
        if ($row['statusas'] !== 'sukurta' || $row['ar_uzpildyta'] !== '0' || ! $title || ! $employer || ! $municipality) {
            return null;
        }
        $driver = str_starts_with($code, '8332') && preg_match('/\bC\s*\+?\s*E\b/iu', $title.' '.$description);
        // LPK stock, transport, freight and manufacturing groups. Exclude generic drivers and construction.
        $logistics = preg_match('/^(1324|3331|4321|4323|8344|9333)\d{2}$/D', $code) || preg_match('/logistik|ekspedit|sandėl/iu', $title);
        $production = preg_match('/^(1321|2141|3122|4322|72[12]|75|81|82|932)\d+$/D', $code)
            || preg_match('/gamyb|gaminimo|gamin(ių|imo) surink/iu', $title);
        if (str_starts_with($code, '8332') ? ! $driver : (! $logistics && ! $production)) {
            return null;
        }

        $pay = $basis = $currency = null;
        foreach (['prelim', 'vid', 'maks'] as $type) {
            $amount = $row[$type.'_darbo_uzmokestis'];
            if (is_numeric($amount) && $amount > 0 && preg_match('/^[A-Z]{3}$/D', (string) $row['valiuta'])) {
                $pay = $amount;
                $basis = $type;
                $currency = $row['valiuta'];
                break;
            }
        }
        // Keep only an introductory excerpt. Drop instructions, free-form contact details and links.
        $intro = preg_split('~\b(?:kontakt\w*|telefon\w*|tel\b|skambin\w*|kreiptis|siųs\w*|el\.\s*p|CV\b|www\.|https?://)|\S+@|\+?\d[\s().-]*(?:\d[\s().-]*){6}~iu', $description, 2)[0] ?? '';

        return [
            'facts' => ExternalVacancyFacts::extract('LT', $row),
            'number' => $row['darbo_vietos_id'], 'title' => $title, 'employer' => $employer, 'municipality' => $municipality,
            'lpk' => LpkCode::k6($code) !== null ? $code : null,
            'summary' => Str::limit(trim($intro), 280, '…', preserveWords: true),
            'pay' => $pay, 'pay_basis' => $basis, 'currency' => $currency,
            'published_on' => $row['ikelimo_data'], 'expires_on' => $row['galioja_iki'], 'listed' => true,
        ];
    }

    private function plain(?string $text): string
    {
        return Str::squish(strip_tags(html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5)));
    }
}
