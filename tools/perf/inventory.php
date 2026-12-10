<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Route;

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$operations = [];
foreach (Route::getRoutes()->getRoutes() as $route) {
    if (! str_starts_with($route->uri(), 'api/')) {
        continue;
    }

    $handler = $route->getActionName();
    $requests = [];
    if ($handler !== 'Closure') {
        [$controller, $method] = str_contains($handler, '@') ? explode('@', $handler, 2) : [$handler, '__invoke'];
        foreach ((new ReflectionMethod($controller, $method))->getParameters() as $parameter) {
            $type = $parameter->getType();
            if ($type instanceof ReflectionNamedType && is_subclass_of($type->getName(), FormRequest::class)) {
                $requests[] = $type->getName();
            }
        }
    }

    $operations[] = [
        'uri' => '/'.$route->uri(),
        'methods' => $route->methods(),
        'name' => $route->getName(),
        'module' => $route->getAction('business_module'),
        'handler' => $handler,
        'requests' => $requests,
    ];
}
usort($operations, fn (array $first, array $second) => [$first['uri'], $first['methods']] <=> [$second['uri'], $second['methods']]);

echo "[\n".implode(",\n", array_map(
    fn (array $operation) => '  '.json_encode($operation, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    $operations,
))."\n]\n";
