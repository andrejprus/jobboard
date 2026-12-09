<?php

namespace Tests\Feature\HttpValidation;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class RequestBoundaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_notification_pagination_is_validated_for_both_audiences(): void
    {
        foreach (['candidate' => $this->seeker(), 'employer' => $this->employer()] as $audience => $actor) {
            Sanctum::actingAs($actor);
            $path = '/api/v1/'.$audience.'/notifications';

            foreach (['0', '-1', 'invalid', '1000001'] as $page) {
                $this->getJson($path.'?page='.$page)->assertUnprocessable()->assertJsonValidationErrors('page');
            }

            $this->getJson($path.'?page[]=2')->assertUnprocessable()->assertJsonValidationErrors('page');
            $this->getJson($path.'?include[]=owner')->assertUnprocessable()->assertJsonValidationErrors('include');
            $this->getJson($path.'?page=2')->assertOk()->assertJsonPath('meta.current_page', 2);
        }
    }

    public function test_notification_company_selection_cannot_coerce_input_or_select_another_tenant(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        Sanctum::actingAs($owner);
        $path = '/api/v1/employer/notifications';

        $this->getJson($path.'?company_id[]=1')->assertUnprocessable()->assertJsonValidationErrors('company_id');
        $this->getJson($path.'?company_id='.$other->company->id)->assertForbidden();
        $this->getJson($path.'?company_id='.$owner->company->id)->assertOk();
    }

    public function test_route_number_validation_keeps_the_full_integer_range_and_rejects_overflow(): void
    {
        $id = (string) PHP_INT_MAX;
        $route = Route::getRoutes()->match(Request::create('/api/v1/regions/'.$id));
        $this->assertSame($id, $route->parameter('region'));
        $this->getJson('/api/v1/regions/'.$id.'0')->assertNotFound();
        $this->getJson('/api/v1/regions/not-an-id')->assertNotFound();
    }

    public function test_admin_search_contracts_validate_operational_filters_and_page_sizes(): void
    {
        Sanctum::actingAs($this->admin());

        foreach (['audit-log', 'security', 'moderation'] as $list) {
            $path = '/api/v1/admin/'.$list;
            $this->getJson($path.'?per_page=51')->assertUnprocessable()->assertJsonValidationErrors('per_page');
            $this->getJson($path.'?page=2')->assertOk()->assertJsonPath('meta.current_page', 2);
        }

        $this->getJson('/api/v1/admin/security?status=unknown')->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->getJson('/api/v1/admin/moderation?status=unknown')->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->getJson('/api/v1/admin/monitoring?period[]=week')->assertUnprocessable()->assertJsonValidationErrors('period');
    }

    public function test_admin_catalog_rejects_filters_that_previously_fell_back_to_a_different_query(): void
    {
        Sanctum::actingAs($this->admin());

        $this->getJson('/api/v1/admin/jobs?status=unknown')->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->getJson('/api/v1/admin/jobs?sort=email')->assertUnprocessable()->assertJsonValidationErrors('sort');
        $this->getJson('/api/v1/admin/companies?sort=title')->assertUnprocessable()->assertJsonValidationErrors('sort');
        $this->getJson('/api/v1/admin/applications?status=unknown')->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->getJson('/api/v1/admin/jobs?sort=title&direction=asc&status=paused')->assertOk();
        $this->getJson('/api/v1/admin/companies?sort=name&status=verified')->assertOk();
        $this->getJson('/api/v1/admin/applications?status=interview')->assertOk();
    }
}
