<?php

namespace Tests\Feature\Validation;

use App\Enums\Jobs\SalaryPeriod;
use App\Filters\Jobs\JobSearchFilters;
use App\Http\Requests\Applications\SubmitApplicationRequest;
use App\Http\Requests\Geography\StoreGeographyRequest;
use App\Http\Requests\Geography\UpdateGeographyRequest;
use App\Http\Requests\Identity\RegistrationRequest;
use App\Http\Requests\Interviews\ScheduleInterviewRequest;
use App\Http\Requests\Jobs\JobSearchRequest;
use App\Http\Requests\Seo\SeoDocumentRequest;
use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class ClientValidationRulesTest extends TestCase
{
    use RefreshDatabase;

    private function hints(string $routeName, string $request, array $parameters = []): array
    {
        require_once base_path('tools/validation/ClientField.php');
        require_once base_path('tools/validation/ClientRuleReader.php');
        $route = Route::getRoutes()->getByName($routeName);
        $this->assertNotNull($route);

        return (new \ClientRuleReader)->fields($request, $parameters + $route->defaults, $route->methods(), $route->parameterNames(), $routeName);
    }

    public function test_search_hints_include_every_salary_period_and_the_reported_option(): void
    {
        $hints = $this->hints('legacy.jobs.index', JobSearchRequest::class);

        $this->assertSame([...SalaryPeriod::values(), JobSearchFilters::AS_REPORTED], $hints['salary_period']['enum']);
    }

    public function test_registration_hints_are_independent_of_accounts_and_the_real_request_still_validates(): void
    {
        $user = User::factory()->create();
        $queries = [];
        DB::listen(static function ($event) use (&$queries): void {
            $queries[] = $event->sql;
        });
        $candidate = $this->hints('auth.register.candidate', RegistrationRequest::class);
        $employer = $this->hints('auth.register.employer', RegistrationRequest::class);
        $this->assertSame([], $queries);
        $this->assertSame(['maxLength' => 255, 'required' => true, 'type' => 'email'], $candidate['email']);
        $this->assertArrayNotHasKey('required', $candidate['country_code']);
        $this->assertTrue($employer['country_code']['required']);
        $this->assertTrue($employer['password']['confirmed']);
        $this->assertSame(12, $employer['password']['minLength']);
        $this->assertStringNotContainsString($user->email, json_encode($employer, JSON_THROW_ON_ERROR));

        $this->postJson(route('auth.register.candidate', absolute: false), [
            'email' => 'incorrect', 'password' => 'short', 'password_confirmation' => 'different',
        ], [...$this->spaHeaders(), 'Accept-Language' => 'lt'])->assertUnprocessable()->assertHeader('Content-Language', 'lt')
            ->assertJsonValidationErrors(['email', 'password', 'first_name']);
        $this->assertSame(1, User::query()->count());
    }

    public function test_scoped_form_hints_preserve_conditions_and_the_write_route_remains_protected(): void
    {
        $interview = $this->hints('audience.employer.interviews.store', ScheduleInterviewRequest::class);
        $this->assertSame(['field' => 'status', 'values' => ['cancelled', 'completed']], $interview['format']['requiredUnless']);
        $this->postJson(route('audience.employer.interviews.store', absolute: false), [])->assertUnauthorized();

        $settings = $this->hints('audience.admin.seo.store', SeoDocumentRequest::class, ['section' => 'settings']);
        $templates = $this->hints('audience.admin.seo.store', SeoDocumentRequest::class, ['section' => 'templates']);
        $this->assertSame(100, $settings['site_name']['maxLength']);
        $this->assertArrayNotHasKey('site_name', $templates);
        $this->assertTrue($templates['type']['required']);
    }

    public function test_geography_hints_preserve_partial_updates_and_optional_dictionary_entries(): void
    {
        $store = $this->hints('audience.admin.geography.store', StoreGeographyRequest::class, ['kind' => 'cities']);
        $update = $this->hints('audience.admin.geography.update', UpdateGeographyRequest::class, ['kind' => 'cities']);
        $this->assertTrue($store['country_id']['required']);
        $this->assertTrue($store['name']['required']);
        $this->assertArrayNotHasKey('required', $update['name']);
        $this->assertArrayNotHasKey('required', $update['labels']);
        $this->assertSame(255, $update['labels.*']['maxLength']);
        $this->assertSame(100, $update['alternate_names']['maxItems']);
        $this->assertSame(-180, $update['longitude']['min']);
    }

    public function test_legacy_and_candidate_application_uploads_use_their_own_limits(): void
    {
        $legacy = $this->hints('legacy.applications.store', SubmitApplicationRequest::class);
        $candidate = $this->hints('audience.candidate.apply', SubmitApplicationRequest::class);
        $this->assertSame(2048, $legacy['resume']['maxFileKiB']);
        $this->assertSame(10240, $candidate['resume']['maxFileKiB']);
        $this->assertArrayNotHasKey('confirmation', $legacy);
        $this->assertArrayNotHasKey('required', $candidate['idempotency_key']);
    }
}
