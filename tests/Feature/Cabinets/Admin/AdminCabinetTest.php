<?php

namespace Tests\Feature\Cabinets\Admin;

use App\Enums\Identity\AdminLevel;
use App\Models\Applications\Application;
use App\Models\AtsPipeline\RecruitmentCase;
use App\Models\AtsPipeline\RecruitmentStageTransition;
use App\Models\Audit\AuditLog;
use App\Models\Companies\Company;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\JobCategories\Category;
use App\Models\Jobs\JobListing;
use App\Models\Localization\TranslatorGrant;
use App\Models\Messaging\Message;
use App\Models\Moderation\Report;
use App\Models\Verification\CompanyVerificationDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminCabinetTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('adminCabinetAccess')]
    public function test_admin_sections_follow_the_assigned_level(?AdminLevel $level, array $allowed): void
    {
        $admin = $level === null ? $this->admin(attributes: ['admin_level' => null]) : $this->admin($level);
        if (in_array($level, [AdminLevel::Translator, AdminLevel::TranslationReviewer], true)) {
            TranslatorGrant::query()->insert([
                'user_id' => $admin->id,
                'locales' => json_encode(['lt'], JSON_THROW_ON_ERROR),
                'domains' => '[]',
                'updated_at' => now(),
            ]);
        }
        Sanctum::actingAs($admin);

        $sections = [
            'dashboard' => 'dashboard',
            'users' => 'users',
            'companies' => 'companies',
            'candidates' => 'candidates',
            'jobs' => 'jobs',
            'applications' => 'applications',
            'moderation' => 'moderation',
            'content' => 'content',
            'geography' => 'geography/countries',
            'categories' => 'references/categories',
            'skills' => 'references/skills',
            'languages' => 'languages',
            'translations' => 'translation-workspace/overview?locale=lt',
            'providers' => 'translation-workspace/provider-settings/deepl',
            'monitoring' => 'monitoring',
            'audit' => 'audit-log',
            'settings' => 'settings',
        ];
        foreach ($sections as $section => $path) {
            $this->getJson('/api/v1/admin/'.$path)->assertStatus(in_array($section, $allowed, true) ? 200 : 403);
        }
    }

    public static function adminCabinetAccess(): array
    {
        return [
            'owner' => [AdminLevel::Owner, [
                'dashboard', 'users', 'companies', 'candidates', 'jobs', 'applications', 'moderation', 'content', 'geography', 'categories', 'skills', 'languages',
                'translations', 'providers', 'monitoring', 'audit', 'settings',
            ]],
            'moderator' => [AdminLevel::Moderator, ['dashboard', 'users', 'companies', 'candidates', 'jobs', 'applications', 'moderation', 'content', 'geography', 'categories', 'skills']],
            'technical' => [AdminLevel::Technical, ['dashboard', 'monitoring', 'audit']],
            'analyst' => [AdminLevel::Analyst, ['dashboard']],
            'translator' => [AdminLevel::Translator, ['translations']],
            'translation reviewer' => [AdminLevel::TranslationReviewer, ['translations']],
            'translation manager' => [AdminLevel::TranslationManager, ['translations', 'languages']],
            'unassigned level' => [null, []],
        ];
    }

    public function test_application_detail_is_separate_from_private_applicant_materials_and_bounded(): void
    {
        $employer = $this->employer();
        $job = JobListing::factory()->for($employer->company)->create();
        $application = Application::factory()->for($job, 'job')->create([
            'cover_letter' => 'Private fixture letter', 'screening_answers' => ['Private fixture answer'],
        ]);
        $otherCompany = $this->employer()->company;
        $otherJob = JobListing::factory()->for($otherCompany)->create();
        $otherApplication = Application::factory()->for($otherJob, 'job')->create();
        $path = '/api/v1/admin/applications/'.$application->id;
        $now = now()->startOfSecond();
        RecruitmentCase::query()->insert([
            'application_id' => $application->id, 'company_id' => $employer->company->id,
            'stage_key' => 'interview', 'public_status' => 'interview', 'stage_changed_at' => $now,
            'closing_reason' => 'Private fixture reasoning',
        ]);
        $transition = [
            'application_id' => $application->id, 'company_id' => $employer->company->id,
            'actor_id' => $employer->id, 'from_stage' => 'internal-stage-a', 'to_stage' => 'internal-stage-b',
            'public_status' => 'reviewed', 'created_at' => $now->copy()->subHour(),
        ];
        RecruitmentStageTransition::query()->insert(array_fill(0, 27, $transition));
        $latest = RecruitmentStageTransition::query()->insertGetId([...$transition, 'public_status' => 'interview', 'created_at' => $now]);
        RecruitmentStageTransition::query()->insert([...$transition, 'application_id' => $otherApplication->id, 'company_id' => $otherCompany->id,
            'public_status' => 'rejected', 'created_at' => $now]);
        RecruitmentStageTransition::query()->insert([...$transition, 'public_status' => null, 'created_at' => $now]);

        $this->getJson($path)->assertUnauthorized();
        foreach ([$application->user, $employer, $this->admin(AdminLevel::Analyst)] as $denied) {
            Sanctum::actingAs($denied);
            $this->getJson($path)->assertForbidden();
        }

        Sanctum::actingAs($this->admin(AdminLevel::Moderator));
        $response = $this->getJson($path)->assertOk()
            ->assertJsonPath('data.job', $job->title)
            ->assertJsonPath('data.status', 'interview')
            ->assertJsonCount(25, 'data.status_history')
            ->assertJsonPath('data.status_history.0', ['id' => $latest, 'status' => 'interview', 'created_at' => $now->toIso8601String()])
            ->assertJsonMissingPath('data.status_history.0.actor_id')
            ->assertJsonMissingPath('data.resume_path')
            ->assertDontSee('Private fixture')
            ->assertDontSee('internal-stage');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control') ?? '');
        $this->assertNotContains('rejected', array_column($response->json('data.status_history'), 'status'));
        $this->getJson('/api/v1/admin/applications/99999999')->assertNotFound();
        $this->postJson($path.'/resume', ['justification' => 'Check a private application file'])->assertForbidden();
        $this->getJson('/api/v1/admin/applications?status=interview')->assertOk()
            ->assertJsonPath('data.0.id', $application->id)->assertJsonMissingPath('data.0.status_history');

        $application->update(['withdrawn_at' => $now]);
        $this->getJson($path)->assertOk()->assertJsonPath('data.status', 'withdrawn')
            ->assertJsonPath('data.withdrawn_at', $now->toIso8601String());
        $this->getJson('/api/v1/admin/applications?status=withdrawn')->assertOk()->assertJsonPath('data.0.id', $application->id);
        $this->getJson('/api/v1/admin/applications?status=interview')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_dashboard_uses_real_figures_and_does_not_give_analysts_technical_information(): void
    {
        $company = $this->employer()->company;
        $candidate = $this->seeker();
        $job = JobListing::factory()->for($company)->create(['status' => 'active']);
        Application::factory()->for($candidate)->for($job, 'job')->create();
        JobListing::factory()->create(['status' => 'active']);
        $this->getJson('/api/v1/admin/dashboard')->assertUnauthorized();

        Sanctum::actingAs($candidate);
        $this->getJson('/api/v1/admin/dashboard')->assertForbidden();

        Sanctum::actingAs($this->admin('analyst'));
        $this->getJson("/api/v1/admin/dashboard?company={$company->id}")
            ->assertOk()->assertJsonPath('data.metrics.jobs_active', 1)
            ->assertJsonPath('data.metrics.applications', 1)
            ->assertJsonMissingPath('data.technical');
        $this->getJson('/api/v1/admin/monitoring')->assertForbidden();

        Sanctum::actingAs($this->admin('technical'));
        $this->getJson('/api/v1/admin/monitoring')->assertOk()->assertJsonPath('data.database.status', 'ok');
        $this->getJson('/api/v1/admin/backup')->assertOk()->assertJsonPath('data.scheduled', false);
    }

    public function test_dashboard_filters_by_canonical_geography_with_repeated_city_names(): void
    {
        $country = Country::query()->where('code', 'LT')->first(['id'])?->getRawOriginal('id');
        $places = [];
        foreach (['LT-SA' => 'Šiaulių apskritis', 'LT-VL' => 'Vilniaus apskritis'] as $code => $name) {
            $region = Region::query()->insertGetId([
                'country_id' => $country, 'code' => $code, 'name' => $name,
                'native_name' => $name, 'slug' => strtolower($code), 'type' => 'county', 'search_name' => strtolower($code),
            ]);
            $city = City::query()->insertGetId([
                'country_id' => $country, 'region_id' => $region, 'name' => 'Šiauliai',
                'native_name' => 'Šiauliai', 'slug' => 'siauliai', 'type' => 'city', 'search_name' => 'siauliai',
            ]);
            $location = ['country' => 'LT', 'region_id' => $region, 'city_id' => $city];
            $candidate = $this->seeker();
            $candidate->careerProfile()->create(['data' => [...$location, 'country_code' => 'LT', 'city' => 'Šiauliai']]);
            $company = $this->employer()->company;
            $job = JobListing::factory()->for($company)->create(['country' => 'LT', 'city' => 'Šiauliai']);
            $job->jobFormDetails()->create(['data' => ['location' => $location]]);
            Application::factory()->for($candidate)->for($job, 'job')->create();
            $places[] = $location;
        }

        Sanctum::actingAs($this->admin('analyst'));
        $this->getJson('/api/v1/admin/dashboard?country=LT&city='.urlencode('Šiauliai'))
            ->assertOk()->assertJsonPath('data.metrics.jobs_active', 2);
        $query = http_build_query([...$places[0], 'country' => null, 'country_code' => 'LT']);
        $this->getJson('/api/v1/admin/dashboard?'.$query)->assertOk()
            ->assertJsonPath('data.metrics.jobs_active', 1)
            ->assertJsonPath('data.metrics.applications', 1)
            ->assertJsonPath('data.metrics.candidates', 1)
            ->assertJsonPath('data.metrics.companies', 1);
        $badQuery = http_build_query(['country_code' => 'LT', 'region_id' => $places[1]['region_id'], 'city_id' => $places[0]['city_id']]);
        $this->getJson('/api/v1/admin/dashboard?'.$badQuery)->assertUnprocessable()->assertJsonValidationErrors('city_id');
    }

    public function test_user_catalog_is_filtered_and_user_changes_are_permission_checked_and_audited(): void
    {
        $candidate = $this->seeker(['name' => 'Example Candidate']);
        $candidate->createToken('fixture');
        $owner = $this->admin();
        Sanctum::actingAs($this->admin('moderator'));

        $this->getJson('/api/v1/admin/users?search=Example&role=candidate&per_page=1')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $candidate->id)
            ->assertJsonMissingPath('data.0.password')->assertJsonMissingPath('data.0.remember_token');

        $this->patchJson("/api/v1/admin/users/{$owner->id}", ['action' => 'block', 'reason' => 'Fixture case'])
            ->assertForbidden();
        $this->patchJson("/api/v1/admin/users/{$candidate->id}", ['action' => 'role', 'role' => 'employer'])
            ->assertForbidden();
        $this->patchJson("/api/v1/admin/users/{$candidate->id}", ['action' => 'block', 'reason' => 'Fixture case'])->assertOk();
        $this->assertNotNull($candidate->fresh()->blocked_at);
        $this->assertDatabaseCount(PersonalAccessToken::class, 0);
        $this->assertDatabaseHas(AuditLog::class, ['action' => 'user.block', 'subject_id' => $candidate->id]);
    }

    public function test_company_verification_and_vacancy_moderation_have_separate_attributable_states(): void
    {
        $admin = $this->admin('moderator');
        $company = $this->employer()->company;
        $job = JobListing::factory()->for($company)->create(['status' => 'active']);

        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/companies/{$company->id}", ['action' => 'request_documents', 'note' => 'Submit the registration document.'])
            ->assertOk()->assertJsonPath('data.verification_status', 'documents_requested');
        $this->patchJson("/api/v1/admin/companies/{$company->id}", ['action' => 'verify'])
            ->assertOk()->assertJsonPath('data.verification_status', 'verified');
        $this->assertSame($admin->id, $company->fresh()->verified_by);

        $this->patchJson("/api/v1/admin/jobs/{$job->id}", ['action' => 'hide', 'note' => 'Fixture policy breach.'])->assertOk();
        $this->getJson('/api/v1/admin/jobs?moderation_status=hidden')->assertOk()
            ->assertJsonPath('data.0.moderation_status', 'hidden');
        $this->getJson("/api/v1/admin/jobs/{$job->id}")->assertOk()
            ->assertJsonPath('data.history.0.action', 'job.hide');
        $this->getJson("/api/jobs/{$job->slug}")->assertNotFound();
    }

    public function test_translations_have_versions_and_reference_data_keeps_legacy_identifiers(): void
    {
        $category = Category::factory()->create(['name' => 'Engineering']);
        Sanctum::actingAs($this->admin());
        $item = $this->getJson('/api/v1/admin/references/categories')->assertOk()->json('data.0');
        $this->assertSame($category->id, $item['id']);
        $this->patchJson("/api/v1/admin/references/categories/{$category->id}", [
            'name' => 'Technology', 'labels' => ['lt' => 'Technologijos'], 'active' => false,
        ])->assertOk()->assertJsonPath('data.id', $category->id)->assertJsonPath('data.active', false);
        $this->assertSame('Technology', $category->fresh()->name);

        $this->putJson('/api/v1/admin/languages/lt', ['name' => 'Lietuvių', 'active' => true])->assertOk();
        $this->putJson('/api/v1/admin/translations/lt', ['entries' => ['moderation.open' => 'Atvira']])
            ->assertOk()->assertJsonPath('data.version', 1);
        $this->putJson('/api/v1/admin/translations/lt', ['entries' => ['moderation.open' => 'Nauja']])
            ->assertOk()->assertJsonPath('data.version', 2);
        $this->getJson('/api/v1/admin/translations/lt?version=1')->assertOk()
            ->assertJsonPath('data.entries', ['moderation.open' => 'Atvira']);
        $this->putJson('/api/v1/admin/translations/lt', ['entries' => ['../../exec.php' => 'data']])
            ->assertUnprocessable();
    }

    public function test_only_justified_permissions_allow_reviewing_the_message_tied_to_a_complaint(): void
    {
        $message = Message::factory()->create(['content' => 'Fixture complaint evidence']);
        $report = Report::factory()->create(['reportable_type' => (new Message)->getMorphClass(), 'reportable_id' => $message->id]);
        Sanctum::actingAs($this->admin('moderator'));
        $this->getJson('/api/v1/admin/moderation')->assertOk()->assertDontSee('Fixture complaint evidence');
        $this->postJson("/api/v1/admin/moderation/{$report->id}/message", ['justification' => 'Investigate misconduct'])->assertForbidden();

        Sanctum::actingAs($this->admin());
        $this->postJson("/api/v1/admin/moderation/{$report->id}/message", ['justification' => 'short'])->assertUnprocessable();
        $this->postJson("/api/v1/admin/moderation/{$report->id}/message", ['justification' => 'Investigate misconduct'])
            ->assertOk()->assertJsonPath('data.content', 'Fixture complaint evidence');
        $this->assertDatabaseHas(AuditLog::class, ['action' => 'report.message_reviewed', 'subject_id' => $report->id]);

        Report::query()->where('id', $report->id)->update(['reportable_type' => (new JobListing)->getMorphClass()]);
        $this->postJson("/api/v1/admin/moderation/{$report->id}/message", ['justification' => 'Investigate misconduct'])->assertNotFound();
    }

    public function test_private_verification_document_read_is_company_scoped_and_audited(): void
    {
        Storage::fake('local');
        $company = Company::factory()->create();
        $other = Company::factory()->create();
        $path = 'company-verification/test-proof.pdf';
        Storage::disk('local')->put($path, '%PDF-1.4 fixture proof');
        $id = CompanyVerificationDocument::query()->insertGetId([
            'company_id' => $company->id, 'name' => 'proof.pdf', 'path' => $path,
            'mime_type' => 'application/pdf', 'size_bytes' => 22, 'created_at' => now(),
        ]);
        $request = ['justification' => 'Check incorporation evidence'];

        Sanctum::actingAs($this->admin('analyst'));
        $this->postJson("/api/v1/admin/companies/{$company->id}/verification-documents/{$id}", $request)->assertForbidden();

        Sanctum::actingAs($this->admin('moderator'));
        $this->getJson("/api/v1/admin/companies/{$company->id}")->assertOk()
            ->assertJsonPath('data.verification_documents.0.id', $id)->assertJsonMissingPath('data.verification_documents.0.path');
        $this->postJson("/api/v1/admin/companies/{$other->id}/verification-documents/{$id}", $request)->assertNotFound();
        $this->postJson("/api/v1/admin/companies/{$company->id}/verification-documents/{$id}", ['justification' => 'short'])->assertUnprocessable();
        $response = $this->postJson("/api/v1/admin/companies/{$company->id}/verification-documents/{$id}", $request);
        $response->assertOk()->assertDownload('proof.pdf');
        $this->assertSame('%PDF-1.4 fixture proof', $response->streamedContent());
        $this->assertDatabaseHas(AuditLog::class, ['action' => 'company.verification_document_downloaded', 'subject_id' => $company->id]);
    }

    public function test_platform_updates_and_candidate_profile_moderation_have_separate_permissions(): void
    {
        $candidate = $this->seeker(['name' => 'Admin test applicant']);

        Sanctum::actingAs($this->admin('moderator'));
        $this->patchJson('/api/v1/admin/settings', ['registration_enabled' => false])->assertForbidden();
        $this->getJson('/api/v1/admin/candidates?search=Admin%20test')->assertOk()
            ->assertJsonPath('data.0.id', $candidate->id)
            ->assertJsonPath('data.0.completion_percent', 0)
            ->assertJsonMissingPath('data.0.email');
        $this->postJson("/api/v1/admin/candidates/{$candidate->id}/contacts", ['justification' => 'Investigate reported abuse'])->assertForbidden();
        $this->patchJson("/api/v1/admin/candidates/{$candidate->id}", ['hidden' => true, 'note' => 'Complaint upheld.'])
            ->assertOk()->assertJsonPath('data.status', 'hidden');
        $this->getJson('/api/v1/admin/candidates?status=active')->assertOk()->assertJsonPath('meta.total', 0);

        Sanctum::actingAs($this->admin());
        $this->patchJson('/api/v1/admin/settings', ['registration_enabled' => false])->assertOk()
            ->assertJsonPath('data.registration_enabled', false);
        $this->assertDatabaseHas(AuditLog::class, ['action' => 'platform.settings_updated']);
        $this->postJson("/api/v1/admin/candidates/{$candidate->id}/contacts", ['justification' => 'Investigate reported abuse'])
            ->assertOk()->assertJsonPath('data.email', $candidate->email);
        $this->assertDatabaseHas(AuditLog::class, ['action' => 'candidate.contacts_accessed', 'subject_id' => $candidate->id]);
    }

    public function test_only_published_content_and_active_reference_entries_are_served_publicly(): void
    {
        $category = Category::factory()->create(['name' => 'Fixture engineering']);
        Sanctum::actingAs($this->admin());
        $this->patchJson("/api/v1/admin/references/categories/{$category->id}", ['active' => false])->assertOk();
        $this->putJson('/api/v1/admin/content/privacy/en', ['title' => 'Privacy', 'body' => 'Draft fixture', 'published' => false])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/public/references/categories')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/public/content/privacy')->assertNotFound();
        $this->getJson('/api/v1/public/languages')->assertOk()->assertJsonPath('data.0.code', 'en');

        Sanctum::actingAs($this->admin());
        $this->putJson('/api/v1/admin/content/privacy/en', ['title' => 'Privacy', 'body' => 'Ready for publication', 'published' => true])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/public/content/privacy')->assertOk()->assertJsonPath('data.body', 'Ready for publication');
    }
}
