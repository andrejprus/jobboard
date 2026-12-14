<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Route;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;

if (! isset($argv)) {
    fwrite(STDERR, "Не удалось прочитать аргументы командной строки.\n");
    exit(2);
}

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$details = in_array('--details', $argv, true);
$methods = [];
$operations = [];
foreach (Route::getRoutes()->getRoutes() as $route) {
    if (! str_starts_with($route->uri(), 'api/')) {
        continue;
    }

    $handler = $route->getActionName();
    $requests = [];
    $contracts = [];
    if ($handler !== 'Closure') {
        [$controller, $method] = str_contains($handler, '@') ? explode('@', $handler, 2) : [$handler, '__invoke'];
        $action = new ReflectionMethod($controller, $method);
        foreach ($action->getParameters() as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof ReflectionNamedType && is_subclass_of($type->getName(), FormRequest::class)) {
                $requests[] = $type->getName();
            }
        }
        if ($details && ($file = $action->getFileName()) !== false) {
            $methods[$file] ??= controllerMethods($file);
            $contracts = $methods[$file][$action->getStartLine().':'.$method] ?? [];
        }
    }

    $operations[] = [
        'uri' => '/'.$route->uri(),
        'methods' => $route->methods(),
        'name' => $route->getName(),
        'module' => $route->getAction('business_module'),
        'handler' => $handler,
        'requests' => $requests,
        ...($details ? ['contracts' => $contracts] : []),
    ];
}
usort($operations, fn (array $first, array $second) => [$first['uri'], $first['methods']] <=> [$second['uri'], $second['methods']]);

$inventory = "[\n".implode(",\n", array_map(
    fn (array $operation) => '  '.json_encode($operation, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    $operations,
))."\n]\n";

if (in_array('--check', $argv, true)) {
    if ($inventory !== file_get_contents($root.'/tools/perf/baselines/api-endpoints.json')) {
        fwrite(STDERR, "Устарел реестр API. Сохраните вывод php tools/perf/inventory.php в tools/perf/baselines/api-endpoints.json.\n");
        exit(1);
    }

    echo "API INVENTORY VERIFIED\n";
} else {
    echo $inventory;
}

/** @return array<string, list<string>> */
function controllerMethods(string $file): array
{
    $parser = (new ParserFactory)->createForNewestSupportedVersion();
    $nodes = (new NodeTraverser(new NameResolver))->traverse($parser->parse(file_get_contents($file)) ?? []);
    $finder = new NodeFinder;
    $methods = [];

    foreach ($finder->findInstanceOf($nodes, ClassMethod::class) as $method) {
        $contracts = [];
        foreach ($finder->findInstanceOf($method, Name::class) as $ref) {
            $name = $ref->toString();
            if (preg_match('/^App\\\\(?:Actions|Queries|Http\\\\Resources|Policies)\\\\/', $name)) {
                $contracts[$name] = $name;
            }
        }
        sort($contracts);
        $methods[$method->getStartLine().':'.$method->name->toString()] = $contracts;
    }

    return $methods;
}
