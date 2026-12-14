<?php

namespace Tests\Feature\Architecture;

use App\Console\Commands\Architecture\AuditRestrictions;
use App\Console\Commands\Architecture\CheckArchitecture;
use App\Console\Commands\Architecture\CheckRestrictions;
use App\Console\Commands\Architecture\CheckSeeders;
use App\Console\Commands\Architecture\FunctionalityCoverage;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class RestrictionsTest extends TestCase
{
    public function test_commands_are_discovered_without_legacy_aliases_masking_them(): void
    {
        $commands = Artisan::all();
        foreach ([
            'architecture:check' => CheckArchitecture::class,
            'seeders:check' => CheckSeeders::class,
            'restrictions:audit' => AuditRestrictions::class,
            'restrictions:check' => CheckRestrictions::class,
            'functionality:coverage' => FunctionalityCoverage::class,
        ] as $name => $type) {
            self::assertInstanceOf($type, $commands['jobboard:'.$name] ?? null);
        }
    }

    public function test_it_rejects_restrictions_and_inert_actions_with_source_locations(): void
    {
        $cases = [
            'app/Http/Middleware/DemoAccess.php' => ['demo.middleware', 'class DemoAccess {}'],
            'app/Policies/ProfilePolicy.php' => ['demo.policy', 'if ($user->is_demo) return false;'],
            'app/Enums/Mode.php' => ['demo.enum', 'enum Mode { case Demo; }'],
            'config/account.php' => ['demo.configuration', "return ['mode' => env('DEMO_MODE')];"],
            'app/Http/Controllers/Orders.php' => ['demo.condition', 'if (isDemo()) abort(403);'],
            'database/seeders/PeopleSeeder.php' => ['demo.seed', 'User::factory()->demo()->create();'],
            'app/Actions/Companies/CreateCompany.php' => ['quota.business', 'ApiProblem::when($owner->company()->exists(), 409);'],
            'app/Services/Publish.php' => ['quota.business', 'if ($company->jobs()->count() >= 5) abort(403);'],
            'app/Services/Users.php' => ['quota.business', "return config('jobs.max_active_jobs_per_employer');"],
            'app/Services/Billing.php' => ['plan.lock', 'if (! $user->hasActiveSubscription()) abort(403);'],
            'app/Actions/SendMessage.php' => ['operation.empty', 'function handle() { return true; }'],
            'resources/js/services/write.ts' => ['operation.simulated', 'const save = () => Promise.resolve({ success: true });'],
            'resources/js/Bad.vue' => ['control.dead', '<template><UiButton @click="() => {}">OK</UiButton></template>'],
            'resources/js/Absent.vue' => ['control.dead', '<template><button>Delete</button></template>'],
            'resources/js/NoEdit.vue' => ['control.dead', '<script setup>import { EditableEditTrigger } from "reka-ui"</script><template><EditableEditTrigger><UiButton>Edit</UiButton></EditableEditTrigger></template>'],
            'resources/js/NoDelegate.vue' => ['control.dead', '<template><AlertDialogAction as-child><UiButton>OK</UiButton></AlertDialogAction></template>'],
            'resources/js/NoChild.vue' => ['control.dead', '<script setup>import { AlertDialogAction } from "reka-ui"</script><template><AlertDialogAction><UiButton>OK</UiButton></AlertDialogAction></template>'],
            'resources/js/Link.vue' => ['control.dead', '<template><UiLink href="#">Open</UiLink></template>'],
            'resources/js/Disabled.vue' => ['control.dead', '<template><UiButton disabled @click="save">OK</UiButton></template>'],
            'resources/js/Empty.vue' => ['control.dead', '<script setup>const agree = () => {}</script><template><UiButton @click="agree">OK</UiButton></template>'],
            'resources/js/Locked.vue' => ['plan.lock', '<template><UiButton v-if="tier === Plan.Pro" @click="open">OK</UiButton></template>'],
        ];
        $sources = [];
        foreach ($cases as $path => [, $code]) {
            $sources[$path] = (str_ends_with($path, '.php') ? '<?php' : '')."\n".$code;
        }
        foreach (['restrictions:audit', 'restrictions:check', 'architecture:check'] as $mode) {
            $report = $this->check($sources, $mode, 1);
            foreach ($cases as $file => [$rule]) {
                self::assertNotEmpty(array_filter($report['findings'], static fn ($finding) => $finding['file'] === $file
                    && $finding['line'] === 2 && $finding['rule'] === $rule && $finding['fix'] !== ''), "$file ($rule)");
            }
        }
        $seeders = $this->check($sources, 'seeders:check', 1);
        self::assertSame(['demo.seed'], array_column($seeders['findings'], 'rule'));
    }

    public function test_the_scan_counts_real_controls_and_preserves_technical_guards_and_fixtures(): void
    {
        $sources = [
            'app/Queries/Finder.php' => '<?php /* is_demo */ return Job::query()->limit(50)->paginate(20);',
            'routes/api.php' => "<?php Route::middleware('throttle:10,1')->group('records.php');",
            'app/Services/Import.php' => '<?php $query->chunkById(100, $callback);',
            'database/migrations/2020_add_flags.php' => "<?php return 'is_demo';",
            'database/seeders/CatalogSeeder.php' => '<?php function run(): void { $this->call(CategorySeeder::class); }',
            'tools/execution/inventories/api.json' => '[{"handler":"App\\\\Queries\\\\Finder@save","methods":["PUT"]}]',
            'tools/execution/inventories/routes.json' => '{"frontend":[{"component":"resources/js/modules/account/Editor.vue","name":"account"}]}',
            'resources/js/generated/legacy.ts' => 'const isDemo = true;',
            'resources/js/modules/accounts/tests/form.test.js' => 'const isDemo = true;',
            'resources/js/modules/accounts/form.ts' => 'const account = "https://jobboard.test"; // Never set is_demo',
            'resources/js/modules/account/Editor.vue' => <<<'VUE'
                <script setup>import { EditableCancelTrigger as Cancel } from "reka-ui"</script>
                <template>
                    <UiForm @submit="store">
                        <FormInput :placeholder="t('forms.placeholder')" />
                        <UiButton type="submit" :disabled="saving">Save</UiButton>
                        <UiButton @click="close">Close</UiButton>
                        <Cancel as-child><UiButton>Cancel</UiButton></Cancel>
                        <UiLink :to="{ name: 'user' }">Profile</UiLink>
                    </UiForm>
                </template>
                VUE,
        ];
        $broken = $this->check($sources, 'functionality:coverage', 1);
        self::assertSame(['route.handler'], array_column($broken['findings'], 'rule'));
        $sources['app/Queries/Finder.php'] = '<?php class Finder { public function save() { $this->record->save(); } }';
        $report = $this->check($sources, 'functionality:coverage', 0);
        self::assertSame([], $report['findings']);
        self::assertSame(6, $report['metrics']['files']);
        self::assertSame(1, $report['metrics']['seeders']);
        self::assertSame(4, $report['metrics']['controls']);
        self::assertSame(4, $report['metrics']['connected']);
        self::assertSame(1, $report['metrics']['forms']);
        self::assertSame(1, $report['metrics']['linkedPages']);
        self::assertSame(1, $report['metrics']['linkedEndpoints']);
        self::assertSame(1, $report['metrics']['writes']);
    }

    /**
     * @param  array<string, string>  $sources
     * @return array{metrics: array<string, int>, findings: list<array{file: string, line: int, rule: string, fix: string}>}
     */
    private function check(array $sources, string $mode, int $exit): array
    {
        $fixture = storage_path('framework/restrictions-'.bin2hex(random_bytes(12)));
        try {
            foreach ($sources as $path => $code) {
                File::ensureDirectoryExists(dirname($fixture.'/'.$path));
                File::put($fixture.'/'.$path, $code);
            }
            $process = new Process(['node', base_path('tools/restrictions/check.mjs'), $mode, '--json'], $fixture, ['PHP_BIN' => PHP_BINARY]);
            self::assertSame($exit, $process->run(), $process->getErrorOutput());

            return json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
        } finally {
            File::deleteDirectory($fixture);
        }
    }
}
