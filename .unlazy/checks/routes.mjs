// G4: every registered route points at a controller method that exists.
import { assert, php86, assertPhp86 } from './lib.mjs';

assertPhp86();
const script = `
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
$missing = []; $checked = 0; $api = 0;
$exists = fn ($c, $m) => class_exists($c) && method_exists($c, $m);
if ($exists('App\\\\Http\\\\Controllers\\\\Api\\\\JobController', 'definitelyMissing')) { echo "CONTROL BROKEN"; exit(3); }
foreach (Illuminate\\Support\\Facades\\Route::getRoutes() as $route) {
    $action = $route->getActionName();
    if (str_starts_with($route->uri(), 'api/')) $api++;
    if ($action === 'Closure' || ! str_contains($action, '@')) continue;
    [$class, $method] = explode('@', $action);
    if (! str_starts_with($class, 'App\\\\')) continue;
    $checked++;
    if (! $exists($class, $method)) $missing[] = implode('|', $route->methods()).' '.$route->uri().' -> '.$action;
}
echo json_encode(['checked' => $checked, 'api' => $api, 'missing' => $missing]);
`;
const res = php86(['-r', script]);
assert(res.status === 0, `route inspection failed: ${res.stdout}${res.stderr}`);
const out = JSON.parse(res.stdout.trim());
assert(out.api > 20, `expected the API routes, found ${out.api}`);
assert(out.checked >= out.api, `only ${out.checked} controller routes checked for ${out.api} API routes`);
assert(out.missing.length === 0, `routes without a controller method:\n${out.missing.join('\n')}`);
console.log(`${out.checked} controller routes checked (${out.api} API routes)`);
console.log('ROUTES OK');
