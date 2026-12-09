<?php

namespace Tests\Feature\Validation;

use App\Models\Application;
use App\Models\JobListing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class RecruitmentValidationTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/employer';

    public function test_task_patch_distinguishes_omission_and_explicit_null_and_ignores_privileged_fields(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        Sanctum::actingAs($owner);

        $id = $this->postJson(self::API.'/tasks', [
            'title' => 'Review an application',
            'description' => 'Keep the candidate informed',
            'company_id' => $owner->company->id,
        ])->assertCreated()
            ->assertJsonPath('data.priority', 'normal')
            ->assertJsonPath('data.status', 'open')
            ->json('data.id');

        $this->patchJson(self::API.'/tasks/'.$id, ['status' => 'done'])
            ->assertOk()->assertJsonPath('data.description', 'Keep the candidate informed');
        $this->patchJson(self::API.'/tasks/'.$id, ['description' => null, 'created_at' => '2000-01-01'])
            ->assertOk()->assertJsonPath('data.description', null)
            ->assertJsonPath('data.title', 'Review an application');
        $this->patchJson(self::API.'/tasks/'.$id, ['title' => null])
            ->assertUnprocessable()->assertJsonValidationErrors('title');

        Sanctum::actingAs($other);
        $this->patchJson(self::API.'/tasks/'.$id, ['title' => null])->assertNotFound();
    }

    public function test_task_reuses_the_scoped_application_lookup_for_its_vacancy(): void
    {
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create();
        $application = Application::factory()->for($job, 'job')->create();
        Sanctum::actingAs($owner);

        DB::enableQueryLog();
        try {
            $this->postJson(self::API.'/tasks', [
                'title' => 'Review an application',
                'application_id' => $application->id,
            ])->assertCreated()->assertJsonPath('data.job_id', $job->id);

            $queries = array_column(DB::getQueryLog(), 'query');
            $this->assertCount(1, array_filter($queries, static fn (string $query): bool => str_starts_with($query, 'select "applications"."job_id" from "applications"')));
            $this->assertCount(0, array_filter($queries, static fn (string $query): bool => str_starts_with($query, 'select exists(select * from "job_listings"')
                && str_contains($query, '"job_listings"."id" = ?')));
        } finally {
            DB::disableQueryLog();
        }
    }

    public function test_stage_payloads_allow_legacy_array_keys_and_reject_unknown_nested_values(): void
    {
        Sanctum::actingAs($this->employer());
        $valid = [
            'first' => ['key' => 'sent', 'name' => 'Sent', 'public_status' => 'pending'],
            'second' => ['key' => 'screen', 'name' => 'Screen', 'public_status' => null],
        ];

        $this->putJson(self::API.'/pipeline/stages', ['stages' => $valid])->assertOk()
            ->assertJsonPath('data.0.key', 'sent');
        $valid['second']['created_at'] = '2000-01-01';
        $this->putJson(self::API.'/pipeline/stages', ['stages' => $valid])
            ->assertUnprocessable()->assertJsonValidationErrors('stages.second');
    }

    public function test_report_checks_the_period_and_nested_metric_values(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        Sanctum::actingAs($owner);

        $this->getJson(self::API.'/reports?from=2026-04-04&to=2026-04-03')
            ->assertUnprocessable()->assertJsonValidationErrors('to');
        $this->getJson(self::API.'/reports?metrics[]=jobs&metrics[]=jobs')
            ->assertUnprocessable()->assertJsonValidationErrors('metrics.1');
        $this->getJson(self::API.'/reports?company_id='.$other->company->id.'&format=unknown')->assertForbidden();
    }

    public function test_company_profile_checks_phone_and_urls_before_updating(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        Sanctum::actingAs($owner);

        $this->patchJson(self::API.'/company', [
            'phone' => 'Call after lunch',
            'website' => 'https://account:secret@example.com/',
            'office_photos' => ['https://account:secret@example.com/image.png'],
        ])->assertUnprocessable()->assertJsonValidationErrors(['phone', 'website', 'office_photos.0']);

        $this->patchJson(self::API.'/company', [
            'phone' => '+1 415 555 2671',
            'website' => 'https://example.com/',
            'company_id' => $other->company->id,
        ])->assertForbidden();

        $this->patchJson(self::API.'/company', [
            'phone' => '+1 415 555 2671',
            'website' => 'https://example.com/',
            'office_photos' => ['https://example.com/image.png'],
            'is_verified' => true,
        ])->assertOk()->assertJsonPath('data.profile.phone', '+1 415 555 2671')
            ->assertJsonPath('data.verified', false);
    }

    public function test_every_recruitment_validation_catalogue_preserves_keys_and_placeholders(): void
    {
        $base = Arr::dot(require lang_path('en/recruitment_validation.php'));
        foreach (['lt', 'ru', 'pl', 'lv', 'et', 'uk', 'de', 'fr', 'es', 'it', 'pt'] as $locale) {
            $catalogue = Arr::dot(require lang_path($locale.'/recruitment_validation.php'));
            $this->assertSame(array_keys($base), array_keys($catalogue), $locale);

            foreach ($base as $key => $original) {
                $message = $catalogue[$key];
                preg_match_all('/:[a-z_]+/i', $original, $originalParameters);
                preg_match_all('/:[a-z_]+/i', $message, $translatedParameters);
                $this->assertNotSame('', trim($message), $locale.'.'.$key);
                $this->assertNotSame($original, $message, $locale.'.'.$key);
                $this->assertSame($originalParameters, $translatedParameters, $locale.'.'.$key);
            }
        }
    }

    public function test_a_nested_pipeline_error_uses_the_selected_language(): void
    {
        DB::table('managed_languages')->insert(['code' => 'lt', 'name' => 'Lietuvių', 'active' => true]);
        Sanctum::actingAs($this->employer());

        $this->putJson(self::API.'/pipeline/stages', ['stages' => [
            ['key' => 'review', 'name' => 'Peržiūra', 'public_status' => 'reviewed'],
            ['key' => 'screen', 'name' => 'Atranka'],
        ]], ['Accept-Language' => 'lt'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.stages.0', 'Pirmajame etape turi būti naudojama paraiškos būsena „Išsiųsta“.');
    }

    public function test_scorecard_validation_follows_application_access_and_interview_responses_require_a_new_time(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        $application = Application::factory()->for(JobListing::factory()->for($owner->company), 'job')->create();
        Sanctum::actingAs($other);
        $this->putJson(self::API.'/applications/'.$application->id.'/scorecards', [])->assertNotFound();

        Sanctum::actingAs($owner);
        $this->putJson(self::API.'/applications/'.$application->id.'/scorecards', [])
            ->assertUnprocessable()->assertJsonValidationErrors(['template_id', 'ratings']);
        $id = $this->postJson(self::API.'/interviews', [
            'application_id' => $application->id, 'format' => 'remote',
            'starts_at' => now()->addDay()->toIso8601String(),
            'ends_at' => now()->addDay()->addHour()->toIso8601String(),
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($application->user);
        $this->patchJson('/api/v1/candidate/interviews/'.$id, ['status' => 'reschedule_requested'])
            ->assertUnprocessable()->assertJsonValidationErrors('proposed_at');
    }
}
