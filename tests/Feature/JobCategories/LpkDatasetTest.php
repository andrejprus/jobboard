<?php

namespace Tests\Feature\JobCategories;

use App\Models\Localization\ManagedLocale;
use App\Services\JobCategories\LpkDataset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

final class LpkDatasetTest extends TestCase
{
    use RefreshDatabase;

    public function test_source_validates_every_link_without_converting_strings_to_numbers(): void
    {
        $dataset = LpkDataset::read(['lt']);
        $this->assertSame(['categories' => 44, 'subcategories' => 436, 'professions' => 2608], $dataset->counts());
        $this->assertSame('technology', $dataset->rows['subcategories']['2512']['parent']);
        $this->assertSame('2512', $dataset->rows['professions']['251203']['parent']);
        $this->assertSame('Programinės įrangos kūrėjas', $dataset->rows['professions']['251203']['labels']['lt']);
        foreach (['011001', '021001', '031001'] as $code) {
            $this->assertSame($code, $dataset->rows['professions'][$code]['code']);
            $this->assertSame(substr($code, 0, 4), $dataset->rows['professions'][$code]['parent']);
        }
        $this->assertSame([], $dataset->issues);
        $empty = array_diff(array_column($dataset->rows['subcategories'], 'code'), array_column($dataset->rows['professions'], 'parent'));
        $this->assertEqualsCanonicalizing(['2240', '4414', '6310', '6320', '6330', '6340', '9624'], array_values($empty));
    }

    public static function corruptions(): array
    {
        return [
            ['meta', null, 'schema_version', 2],
            ['occupations', 0, 'code', 111101],
            ['occupations', 1, 'code', '111101'],
            ['occupations', 0, 'subcategory_code', '2512'],
            ['subcategories', 0, 'category_key', '2512'],
            ['categories', 0, 'parent_id', 'design'],
            ['occupations', 0, 'labels', ['lt' => ' ']],
        ];
    }

    #[DataProvider('corruptions')]
    public function test_invalid_structure_is_rejected_before_import(string $section, ?int $index, string $key, mixed $value): void
    {
        $source = json_decode(file_get_contents(database_path('data/occupations/lpk/catalog.json')), true, flags: JSON_THROW_ON_ERROR);
        if ($index === null) {
            $source[$section][$key] = $value;
        } else {
            $source[$section][$index][$key] = $value;
        }
        $this->expectException(RuntimeException::class);
        LpkDataset::validate($source);
    }

    public function test_hidden_locale_and_missing_extra_or_duplicate_keys_cannot_be_masked_by_fallback(): void
    {
        ManagedLocale::query()->forceCreate(['code' => 'fr-CA', 'active' => false, 'name' => 'Français canadien', 'fallback_locale' => 'fr']);
        $this->assertContains('fr-CA', LpkDataset::locales());
        $this->assertContains('fr-CA:missing:251203', LpkDataset::read(['fr-CA'])->issues);
        $dataset = LpkDataset::read(['lt']);
        $errors = $dataset->readTranslations('fr', ["2512\tDéveloppeurs de logiciels", "2512\tDoublon", "999999\tInconnu", "011001\tTODO"]);
        foreach (['missing:251203', 'duplicate:2512', 'extra:999999', 'invalid:011001'] as $failure) {
            $this->assertContains('fr:'.$failure, $errors);
        }
    }

    public function test_every_registered_language_has_a_complete_reviewed_package(): void
    {
        $dataset = LpkDataset::read(LpkDataset::locales());
        $this->assertSame([], array_slice($dataset->issues, 0, 10));
        foreach (LpkDataset::locales() as $locale) {
            foreach ($dataset->rows as $kind => $rows) {
                $this->assertSame(count($rows), count(array_filter($rows, fn ($row) => filled($row['labels'][$locale] ?? null))), $kind.' '.$locale);
            }
        }
        $lines = file(database_path('data/occupations/lpk/en.tsv'), FILE_IGNORE_NEW_LINES);
        $this->assertSame(['en:missing:251203'], $dataset->readTranslations('en', array_filter($lines, fn ($line) => ! str_starts_with($line, "251203\t"))));
    }
}
