<?php

namespace Tests\Unit;

use App\Filters\BooleanSearch;
use PHPUnit\Framework\TestCase;

class BooleanSearchParseTest extends TestCase
{
    private static function group(array $include, array $exclude = []): array
    {
        return ['include' => $include, 'exclude' => $exclude];
    }

    public function test_adjacent_words_and_explicit_and_are_required_together(): void
    {
        $this->assertSame([self::group(['PHP', 'Laravel'])], BooleanSearch::parse('PHP Laravel'));
        $this->assertSame([self::group(['PHP', 'Laravel'])], BooleanSearch::parse('PHP AND Laravel'));
        $this->assertSame([self::group(['PHP', 'Laravel'])], BooleanSearch::parse('  PHP   and   Laravel  '));
    }

    public function test_or_splits_into_alternative_groups_and_binds_looser_than_and(): void
    {
        $this->assertSame([self::group(['Vue']), self::group(['React'])], BooleanSearch::parse('Vue OR React'));
        $this->assertSame(
            [self::group(['PHP', 'Laravel']), self::group(['Vue'])],
            BooleanSearch::parse('PHP AND Laravel or Vue'),
        );
    }

    public function test_not_and_leading_dash_exclude_the_next_term(): void
    {
        $this->assertSame([self::group(['PHP'], ['WordPress'])], BooleanSearch::parse('PHP NOT WordPress'));
        $this->assertSame([self::group(['PHP'], ['WordPress'])], BooleanSearch::parse('PHP -WordPress'));
        $this->assertSame([self::group(['PHP'], ['WordPress', 'Drupal'])], BooleanSearch::parse('PHP not WordPress -Drupal'));
        $this->assertSame([self::group([], ['jQuery'])], BooleanSearch::parse('-jQuery'));
    }

    public function test_quoted_phrases_are_single_terms_and_keep_operators_literal(): void
    {
        $this->assertSame([self::group(['Tailwind CSS'])], BooleanSearch::parse('"Tailwind CSS"'));
        $this->assertSame([self::group(['Vue.js', 'Rock AND Roll'], ['jQuery'])], BooleanSearch::parse('"Vue.js" "Rock AND Roll" -jQuery'));
        $this->assertSame([self::group(['OR'])], BooleanSearch::parse('"OR"'));
        $this->assertSame([self::group(['-literal'])], BooleanSearch::parse('"-literal"'));
        $this->assertSame([self::group(['C++'], ['Java'])], BooleanSearch::parse('C++ NOT "Java"'));
        $this->assertSame([self::group(['Ruby'])], BooleanSearch::parse('"" Ruby "  "'));
    }

    public function test_a_lone_dash_is_a_term_and_empty_or_dangling_queries_yield_no_groups(): void
    {
        $this->assertSame([self::group(['-'])], BooleanSearch::parse('-'));
        $this->assertSame([], BooleanSearch::parse(''));
        $this->assertSame([], BooleanSearch::parse('   '));
        $this->assertSame([], BooleanSearch::parse('AND OR NOT'));
        $this->assertSame([self::group(['PHP'])], BooleanSearch::parse('OR PHP OR'));
    }
}
