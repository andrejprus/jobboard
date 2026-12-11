<?php

namespace Tests\Feature\ApiPerformance\Money;

use App\Models\CandidateProfiles\Profile;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobFormDraft;
use App\Models\Jobs\JobListing;
use App\Support\MinorUnits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class SalaryMinorUnitsTest extends TestCase
{
    use RefreshDatabase;

    private const PREFERENCES = '/api/v1/candidate/preferences';

    private const DRAFTS = '/api/v1/employer/job-form/drafts';

    public function test_candidate_salary_preserves_currency_precision_through_write_read_and_search(): void
    {
        $this->currency('KWD');
        $this->currency('JPY');
        $atLimit = $this->seeker();
        $above = $this->seeker();

        Sanctum::actingAs($atLimit);
        $this->patchJson(self::PREFERENCES, [
            'expected_salary_min' => '1234.567',
            'expected_salary_currency' => 'KWD',
            'expected_salary_period' => 'monthly',
        ])->assertOk()->assertJsonPath('data.expected_salary_min', '1234.567')
            ->assertJsonMissingPath('data.expected_salary_min_minor');
        $this->getJson(self::PREFERENCES)->assertOk()->assertJsonPath('data.expected_salary_min', '1234.567');
        $this->assertDatabaseHas(Profile::class, ['user_id' => $atLimit->id, 'expected_salary_min_minor' => 1234567]);

        $this->patchJson(self::PREFERENCES, ['expected_salary_currency' => 'JPY'])
            ->assertUnprocessable()->assertJsonValidationErrors('expected_salary_min');

        Sanctum::actingAs($above);
        $this->patchJson(self::PREFERENCES, [
            'expected_salary_min' => '1234.568', 'expected_salary_currency' => 'KWD', 'expected_salary_period' => 'monthly',
        ])->assertOk();

        Sanctum::actingAs($this->employer());
        $this->getJson('/api/v1/employer/candidate-search?salary_max=1234.567&currency=kwd')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $atLimit->id)
            ->assertJsonMissingPath('data.0.expected_salary_min_minor');
        $this->getJson('/api/v1/employer/candidate-search?salary_max=1234.5678&currency=kwd')
            ->assertUnprocessable()->assertJsonValidationErrors('salary_max');
    }

    public function test_job_drafts_and_publication_keep_minor_units_and_the_existing_display_format(): void
    {
        $this->currency('KWD');
        Sanctum::actingAs($this->employer());
        $form = [
            'title' => 'Platform engineer',
            'category_id' => Category::factory()->create()->id,
            'job_type_id' => JobType::factory()->create()->id,
            'language' => 'en', 'work_format' => 'remote', 'career_level' => 'senior',
            'description' => ['type' => 'doc', 'content' => [[
                'type' => 'paragraph',
                'content' => [['type' => 'text', 'text' => 'Build and maintain reliable software for our recruitment and analytics platform.']],
            ]]],
            'openings' => 1, 'priority' => 'high',
            'salary' => ['min' => '1234.567', 'max' => '1500.001', 'currency' => 'KWD', 'period' => 'monthly', 'visible' => true],
        ];
        $draft = $this->postJson(self::DRAFTS, ['form' => $form])->assertCreated()
            ->assertJsonPath('data.form.salary.min', '1234.567')->json('data.id');
        $this->assertDatabaseHas(JobFormDraft::class, ['id' => $draft, 'salary_min_minor' => 1234567, 'salary_max_minor' => 1500001]);
        $job = $this->postJson(self::DRAFTS."/{$draft}/publish", ['revision' => 1])->assertOk()->json('data.published_job');
        $this->assertDatabaseHas(JobFormDetails::class, ['job_id' => $job['id'], 'salary_min_minor' => 1234567, 'salary_max_minor' => 1500001]);
        $this->assertDatabaseHas(JobListing::class, ['id' => $job['id'], 'matching_salary_max_minor' => 1500001]);

        $this->getJson('/api/v1/public/jobs/'.$job['slug'])->assertOk()
            ->assertJsonPath('data.form.salary.max', '1500.001')
            ->assertJsonMissingPath('data.form.salary_max_minor');
    }

    public function test_backfill_preserves_legacy_wire_data_and_does_not_round_invalid_precision(): void
    {
        $compatible = $this->seeker();
        $incompatible = $this->seeker();
        $job = JobListing::factory()->create(['salary_range' => 'Depends on experience']);
        $current = ['job_preferences' => [
            'expected_salary_min' => '9000.01', 'expected_salary_currency' => 'JPY', 'expected_salary_period' => 'monthly',
        ]];
        $older = ['preferences' => [
            'minimum_salary' => '9000', 'desired_salary' => 10000, 'currency' => 'jpy', 'salary_period' => 'month',
        ], 'job_preferences' => ['expected_salary_max' => null]];

        Profile::query()->insert([
            ['user_id' => $compatible->id, 'data' => json_encode($older, JSON_THROW_ON_ERROR)],
            ['user_id' => $incompatible->id, 'data' => json_encode($current, JSON_THROW_ON_ERROR)],
        ]);
        JobFormDetails::query()->insert([
            'job_id' => $job->id, 'data' => '{"salary":{"min":"5000","currency":"JPY"}}',
        ]);
        JobListing::query()->where('id', $job->id)->update([
            'matching_requirements' => '{"maximum_salary":9000,"salary_currency":"JPY","salary_period":"month"}',
        ]);

        $migration = require database_path('migrations/2026_12_24_000300_store_exact_salary_amounts.php');
        $migration->down();
        $migration->up();

        $this->assertDatabaseHas(Profile::class, [
            'user_id' => $compatible->id, 'expected_salary_min_minor' => 9000, 'expected_salary_max_minor' => null,
        ]);
        $this->assertDatabaseHas(Profile::class, ['user_id' => $incompatible->id, 'expected_salary_min_minor' => null]);
        $this->assertDatabaseHas(JobFormDetails::class, ['job_id' => $job->id, 'salary_min_minor' => 5000]);
        $this->assertDatabaseHas(JobListing::class, ['id' => $job->id, 'matching_salary_max_minor' => 9000, 'salary_range' => 'Depends on experience']);
        $this->assertSame($older, Profile::query()->where('user_id', $compatible->id)->value('data'));
        $this->assertSame($current, Profile::query()->where('user_id', $incompatible->id)->value('data'));
    }

    public function test_decimal_conversion_handles_iso_precision_without_rounding_or_overflow(): void
    {
        $this->assertSame(0, MinorUnits::of(0.0, 'JPY'));
        $this->assertSame(6300, MinorUnits::of('63.0000', 'EUR'));
        $this->assertSame(1234567, MinorUnits::of('1.234567e3', 'KWD'));
        $this->assertSame(12345, MinorUnits::of('1.2345', 'CLF'));
        $this->assertSame('1.2345', MinorUnits::major(12345, 4));
        $this->assertSame('0.01', MinorUnits::major(1, 2));
        $this->assertNull(MinorUnits::of('1.23456', 'CLF'));
        $this->assertNull(MinorUnits::of('9000.01', 'JPY'));
        $this->assertNull(MinorUnits::of('1', 'XAU'));
        $this->assertNull(MinorUnits::of('999999999999999999999.0', 'EUR'));
        $this->assertNull(MinorUnits::of('9223372036854775808', 'JPY'));
        $this->assertNull(MinorUnits::of('9999999999999999999.99', 'JPY'));
        $this->assertNull(MinorUnits::of('-1', 'EUR'));
        $this->assertNull(MinorUnits::of(INF, 'EUR'));
    }

    private function currency(string $code): void
    {
        ReferenceEntry::query()->insertOrIgnore([
            'kind' => 'currencies', 'code' => strtolower($code), 'name' => $code, 'active' => true,
        ]);
    }
}
