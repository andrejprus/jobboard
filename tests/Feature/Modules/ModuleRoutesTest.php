<?php

namespace Tests\Feature\Modules;

use App\Enums\BusinessModule;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class ModuleRoutesTest extends TestCase
{
    public function test_each_registered_module_has_an_operation_or_route_file(): void
    {
        foreach (BusinessModule::cases() as $module) {
            $operations = glob(app_path('*/'.$module->name.'/*.php'));
            $routes = glob(base_path('routes/api/v1/modules/'.$module->value.'/*.php'));

            self::assertNotEmpty([...$operations, ...$routes], $module->value);
        }
    }

    public function test_versioned_routes_declare_one_functional_owner_and_keep_it_when_cached(): void
    {
        $collection = Route::getRoutes();
        $cached = $collection->compile()['attributes'];
        $owners = [];

        foreach ($collection->getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/')) {
                continue;
            }

            $module = $route->getAction('business_module');
            self::assertIsString($module, $route->uri());
            self::assertNotNull(BusinessModule::tryFrom($module), $route->uri());
            self::assertSame($module, $cached[$route->getName()]['action']['business_module']);
            $owners[$route->getName()] = $module;
        }

        self::assertSame('jobs', $owners['audience.public.jobs.index']);
        self::assertSame('jobs', $owners['audience.employer.job-form.drafts.publish']);
        self::assertSame('job-offers', $owners['audience.candidate.applications.offers.respond']);
        self::assertSame('job-offers', $owners['audience.employer.applications.offers.action']);
        self::assertSame('moderation', $owners['audience.employer.reports.store']);
        self::assertSame('reports', $owners['audience.employer.reports']);
        self::assertSame('messaging', $owners['audience.candidate.messages.index']);
        self::assertSame('messaging', $owners['audience.employer.messages.index']);
    }
}
