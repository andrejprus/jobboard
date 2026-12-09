// G4: every registered route points at a controller method that exists.
import { assert, php86, assertPhp86 } from './lib.mjs';

assertPhp86();
const script = `
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
$missing = []; $checked = 0; $api = 0; $apiChecked = 0;
$exists = fn ($c, $m) => class_exists($c) && method_exists($c, $m);
$control = 'App\\\\Http\\\\Controllers\\\\Jobs\\\\JobController';
if (!$exists($control, 'index') || $exists($control, 'definitelyMissing')) { echo "CONTROL BROKEN"; exit(3); }
foreach (Illuminate\\Support\\Facades\\Route::getRoutes() as $route) {
    $action = $route->getActionName();
    $isApi = str_starts_with($route->uri(), 'api/');
    $api += (int) $isApi;
    $uses = $route->getAction('uses');
    if ($uses instanceof Closure) {
        $apiChecked += (int) $isApi;
        continue;
    }
    if (is_string($uses) && str_contains($uses, '@')) {
        [$class, $method] = explode('@', $uses, 2);
        if ($exists($class, $method)) {
            $checked++;
            $apiChecked += (int) $isApi;
            continue;
        }
    }
    $missing[] = implode('|', $route->methods()).' '.$route->uri().' -> '.$action;
}
echo json_encode(['checked' => $checked, 'api' => $api, 'apiChecked' => $apiChecked, 'missing' => $missing]);
`;
const res = php86(['-r', script]);
assert(res.status === 0, `route inspection failed: ${res.stdout}${res.stderr}`);
const out = JSON.parse(res.stdout.trim());
assert(out.api > 20, `expected the API routes, found ${out.api}`);
assert(out.missing.length === 0, `routes without a controller method:\n${out.missing.join('\n')}`);
assert(out.apiChecked === out.api, `only ${out.apiChecked} API routes checked for ${out.api} API routes`);
console.log(`${out.checked} controller routes checked (${out.api} API routes)`);
console.log('ROUTES OK');
