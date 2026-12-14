<?php

namespace App\Actions\Jobs;

use App\Enums\Jobs\PartnerFeed;
use App\Models\Jobs\PartnerVacancy;
use App\Services\Jobs\ExternalVacancyProjection;
use App\Services\Jobs\JobStreamFeed;
use App\Services\Jobs\JobTechWorkplaces;
use App\Services\Jobs\NvaFeed;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

final readonly class ImportPartnerVacancies
{
    public function __construct(private NvaFeed $latvia, private JobStreamFeed $sweden, private JobTechWorkplaces $workplaces, private LinkPartnerVacancies $links, private ExternalVacancyProjection $projection, private BackfillExternalVacancyFacts $archive) {}

    /** @return array{read:int,selected:int,hidden:int} */
    public function handle(PartnerFeed $feed): array
    {
        return Cache::lock('partner:import:'.$feed->value, 900)->block(1, fn () => $this->refresh($feed));
    }

    /** @return array{read:int,selected:int,hidden:int} */
    private function refresh(PartnerFeed $feed): array
    {
        // Stage only projected public fields. Closing this stream discards an incomplete import.
        $stage = fopen('php://temp/maxmemory:2097152', 'w+b');
        if (! $stage) {
            throw new RuntimeException('partner_staging_failed');
        }
        $started = hrtime(true);
        $today = $feed->today();
        $seen = [];
        $selected = 0;
        $generation = (string) Str::uuid();
        $accept = function (array $row) use ($stage, &$seen, &$selected, $today, $feed, $generation): void {
            if (isset($seen[$row['number']])) {
                throw new RuntimeException('partner_duplicate');
            }
            $seen[$row['number']] = true;
            foreach (['published_on', 'expires_on'] as $key) {
                if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})?)?$/D', $row[$key] ?? '', $parts)
                    || ! checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
                    throw new RuntimeException('partner_invalid_date');
                }
                $row[$key] = $feed === PartnerFeed::JobStream
                    ? CarbonImmutable::parse($row[$key], 'Europe/Stockholm')->setTimezone('Europe/Stockholm')->toDateString()
                    : substr($row[$key], 0, 10);
            }
            if ($row['expires_on'] < $today || $row['published_on'] > $today) {
                return;
            }
            foreach (['pay_min', 'pay_max'] as $key) {
                if ($row[$key] !== null && (! is_numeric($row[$key]) || $row[$key] < 0 || $row[$key] >= 1e12)) {
                    throw new RuntimeException('partner_invalid_salary');
                }
            }
            foreach (['title', 'employer', 'category', 'location'] as $key) {
                $value = Str::squish(strip_tags((string) $row[$key]));
                $value = preg_replace('~https?://\S+|\S+@\S+|(?<!\d)\+?\d(?:[\s().-]*\d){7,}(?!\d)~iu', '', $value);
                $row[$key] = $value ? Str::limit(trim($value), 510, '…') : null;
            }
            if (! $row['title']) {
                throw new RuntimeException('partner_missing_title');
            }
            $row += $this->links->resolve($feed, $row['location'], $row['category'], $row['title']);
            $row['facts'] = $this->projection->encode($feed->value, $row);
            $line = json_encode($row + ['feed' => $feed->value, 'generation' => $generation, 'listed' => true],
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\n";
            if (fwrite($stage, $line) !== strlen($line)) {
                throw new RuntimeException('partner_staging_failed');
            }
            $selected++;
        };
        try {
            if ($feed === PartnerFeed::Nva) {
                foreach ($this->latvia->rows() as $row) {
                    $accept($row);
                }
            } else {
                $this->sweden->read($accept, $this->workplaces->all());
            }
            if (! $selected || ! rewind($stage)) {
                throw new RuntimeException('partner_no_active_records');
            }
            if (hrtime(true) - $started > 750_000_000_000) {
                throw new RuntimeException('partner_timeout');
            }
            $hidden = DB::transaction(function () use ($feed, $stage, $selected, $generation): int {
                $batch = [];
                $written = 0;
                while (($line = fgets($stage)) !== false) {
                    $batch[] = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
                    $written++;
                    if (count($batch) === 200) {
                        PartnerVacancy::query()->upsert($batch, ['feed', 'number']);
                        $batch = [];
                    }
                }
                if ($batch) {
                    PartnerVacancy::query()->upsert($batch, ['feed', 'number']);
                }
                if ($written !== $selected) {
                    throw new RuntimeException('partner_incomplete_stage');
                }

                $hidden = PartnerVacancy::query()->where('feed', $feed->value)->where('listed', true)
                    ->where('generation', '!=', $generation)->update(['listed' => false]);
                $this->archive->handle($feed);

                return $hidden;
            });

            PartnerVacancy::invalidate();

            return ['read' => count($seen), 'selected' => $selected, 'hidden' => $hidden];
        } finally {
            fclose($stage);
        }
    }
}
