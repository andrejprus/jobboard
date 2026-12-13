<?php

namespace Tests\Feature\Jobs;

use App\Services\JobCategories\LpkCode;
use App\Services\JobCategories\LpkDataset;
use Illuminate\Support\Str;
use Normalizer;
use Tests\TestCase;

final class LpkSourceTest extends TestCase
{
    // Computed from the current official CSV exports by tools/occupations/verify_lpk_source.py.
    private const SOURCE_HASHES = [
        'subcategories' => '75765e8819fa962bf2e50a9d76df3e2add9a23fa80bf32a93d29e3abaef6c5c5',
        'professions' => '84ac707458fce505aefb6552568d5dafa7e4d56206232f22a603b98b020c5e09',
    ];

    public function test_all_official_codes_and_lithuanian_names_match_the_verified_lpk_release(): void
    {
        $catalog = LpkDataset::read(['lt']);
        foreach (self::SOURCE_HASHES as $kind => $hash) {
            $rows = $catalog->rows[$kind];
            ksort($rows, SORT_STRING);
            $pairs = '';
            foreach ($rows as $row) {
                $name = Str::squish(Normalizer::normalize($row['labels']['lt']));
                $pairs .= $row['code']."\t".$name."\n";
            }
            $this->assertSame($hash, hash('sha256', $pairs), $kind);
        }
    }

    public function test_every_profession_maps_to_its_official_four_digit_k6_subgroup(): void
    {
        $catalog = LpkDataset::read(['lt']);
        foreach ($catalog->rows['professions'] as $row) {
            $k6 = LpkCode::k6($row['code']);
            $this->assertSame($row['parent'], $k6, $row['code']);
            $this->assertArrayHasKey($k6, $catalog->rows['subcategories']);
        }
        $this->assertSame('8332', LpkCode::k6('833204'));
        $this->assertSame('0110', LpkCode::k6('011001'));
        foreach ([null, '', '8332', '11001', '833 204', "833204\n", '83320a', '8332045'] as $invalid) {
            $this->assertNull(LpkCode::k6($invalid));
        }
    }
}
