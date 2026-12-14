<?php

declare(strict_types=1);

namespace Tests\Feature\Jobs;

use App\Services\Jobs\UztFeed;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

final class UztFeedTest extends TestCase
{
    private const SOURCE = 'https://get.data.gov.lt/datasets/gov/uzt/ldv/Vieta?ar_aktuali_siandien=%221%22&';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    private static function row(int $number): array
    {
        return [
            '_id' => sprintf('00000000-0000-4000-8000-%012d', $number),
            'darbo_vietos_id' => 'TEST-2026-'.$number,
            'profesijos_pareigybes_pav' => 'Sandėlininkas',
            'darbdavys' => 'Bandomoji įmonė',
            'darbo_vietos_sav_pav' => 'Kauno m. sav.',
            'galioja_iki' => '2026-12-30',
            'galioja_nuo' => '2026-12-01',
            'ikelimo_data' => '2026-11-30',
            'profesijos_kodas' => '432101',
            'darbo_aprasymas_lt' => 'Prekių apskaita',
            'prelim_darbo_uzmokestis' => null,
            'vid_darbo_uzmokestis' => 1350,
            'maks_darbo_uzmokestis' => 1599.5,
            'valiuta' => 'EUR',
            'ar_aktuali_siandien' => '1',
            'statusas' => 'sukurta',
            'ar_uzpildyta' => '0',
            'kontrakto_tipas' => 'Neterminuota',
            'darbo_vietu_skaicius' => 1,
            'reik_darbo_patirtis' => 0,
            'reik_gebejimai' => null,
            'reik_issilavinimo_pav' => null,
            'reik_kompetencijos_lt' => null,
            'ar_apgyvendina' => '0',
            'ar_apmoka_keliones' => '0',
            'ar_maitina' => '0',
        ];
    }

    public function test_probe_only_reads_the_five_public_sample_fields(): void
    {
        $columns = ['darbo_vietos_id', 'profesijos_pareigybes_pav', 'darbdavys', 'darbo_vietos_sav_pav', 'galioja_iki'];
        $sample = array_map(static fn (int $id): array => array_intersect_key(self::row($id), array_flip($columns)), range(1, 10));
        Http::fakeSequence()->push(['_data' => $sample]);

        $this->assertSame(10, (new UztFeed)->probe());
        Http::assertSentCount(1);
        Http::assertSent(static fn (Request $request): bool => $request->method() === 'GET'
            && $request->url() === self::SOURCE.'select('.implode(',', $columns).')&limit(10)');
    }

    public function test_all_pages_are_loaded_lazily_and_returned_unchanged(): void
    {
        $first = array_map(self::row(...), range(1, 200));
        $last = array_replace(self::row(201), [
            'profesijos_pareigybes_pav' => null, 'darbo_vietos_sav_pav' => null, 'profesijos_kodas' => null, 'ar_uzpildyta' => '1',
        ]);
        $total = ['_data' => [['count()' => 201]]];
        Http::fakeSequence()->push($total)->push(['_data' => $first])->push(['_data' => [$last]])->push($total);

        $rows = (new UztFeed)->rows();
        Http::assertNothingSent();
        $this->assertSame($first[0], $rows->current());
        Http::assertSentCount(2);
        $this->assertSame([...$first, $last], iterator_to_array($rows));
        $query = self::SOURCE.'select('.implode(',', array_keys($last)).')&sort(_id)&limit(200)';
        Http::assertSentInOrder([self::SOURCE.'count()', $query.'&offset(0)', $query.'&offset(200)', self::SOURCE.'count()']);
    }

    public function test_a_second_page_which_repeats_a_record_is_rejected(): void
    {
        Http::fakeSequence()->push(['_data' => [['count()' => 201]]])
            ->push(['_data' => array_map(self::row(...), range(1, 200))])
            ->push(['_data' => [self::row(1)]]);

        $this->expectExceptionMessage('uzt_feed_repeated_record');
        iterator_count((new UztFeed)->rows());
    }

    public function test_a_change_in_total_prevents_successful_completion(): void
    {
        Http::fakeSequence()->push(['_data' => [['count()' => 1]]])
            ->push(['_data' => [self::row(1)]])->push(['_data' => [['count()' => 2]]]);

        $this->expectExceptionMessage('uzt_feed_changed');
        iterator_count((new UztFeed)->rows());
    }

    public static function invalidPages(): iterable
    {
        $first = self::row(1);
        $second = self::row(2);
        yield 'truncated' => [[$first], 'incomplete_page'];
        yield 'out of order' => [[$second, $first], 'repeated_record'];
        yield 'duplicate record id' => [[$first, array_replace($second, ['_id' => $first['_id']])], 'repeated_record'];
        yield 'unrequested field' => [[$first, $second + ['unexpected' => 'sensitive']], 'invalid_columns'];
        yield 'missing field' => [[$first, array_diff_key($second, ['statusas' => true])], 'invalid_columns'];
        yield 'bad record id' => [[$first, array_replace($second, ['_id' => ''])], 'invalid_field'];
        yield 'ignored query' => [[$first, array_replace($second, ['ar_aktuali_siandien' => '0'])], 'invalid_record'];
        yield 'bad date' => [[$first, array_replace($second, ['galioja_iki' => '2026-02-31'])], 'invalid_date'];
        yield 'invalid payment' => [[$first, array_replace($second, ['vid_darbo_uzmokestis' => 'wrong'])], 'invalid_amount'];
    }

    #[DataProvider('invalidPages')]
    public function test_a_broken_page_yields_no_rows(array $rows, string $reason): void
    {
        Http::fakeSequence()->push(['_data' => [['count()' => 2]]])->push(['_data' => $rows]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('uzt_feed_'.$reason);
        (new UztFeed)->rows()->current();
    }

    public static function invalidResponses(): iterable
    {
        yield 'unavailable' => [['private response'], 503, [], 'invalid_response'];
        yield 'partial content' => [['_data' => []], 206, [], 'invalid_response'];
        yield 'redirect' => [[], 302, ['Location' => 'https://example.invalid/'], 'invalid_response'];
        yield 'malformed JSON' => ['{"_data":[', 200, ['Content-Type' => 'application/json'], 'invalid_json'];
        yield 'truncated body' => [['_data' => []], 200, ['Content-Length' => '400'], 'interrupted'];
        yield 'API error' => [['_data' => [], '_errors' => ['sensitive']], 200, [], 'invalid_payload'];
        yield 'unexpected shape' => [['_data' => [false]], 200, [], 'invalid_payload'];
        yield 'empty feed' => [['_data' => [['count()' => 0]]], 200, [], 'invalid_total'];
    }

    #[DataProvider('invalidResponses')]
    public function test_failure_does_not_expose_a_response_or_continue(mixed $body, int $status, array $headers, string $reason): void
    {
        Http::fakeSequence()->push($body, $status, $headers);
        try {
            iterator_count((new UztFeed)->rows());
            $this->fail('Invalid response accepted.');
        } catch (RuntimeException $exception) {
            $this->assertSame('uzt_feed_'.$reason, $exception->getMessage());
            $this->assertNull($exception->getPrevious());
            Http::assertSentCount(1);
        }
    }

    public function test_a_transport_failure_never_exposes_the_connection_details(): void
    {
        Http::fakeSequence()->pushFailedConnection('private connection details');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('uzt_feed_unavailable');
        (new UztFeed)->probe();
    }
}
