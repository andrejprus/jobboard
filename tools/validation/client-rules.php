<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Router;

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
require __DIR__.'/ClientField.php';
require __DIR__.'/ClientRuleReader.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$routes = [];
$variants = [];
$reader = new ClientRuleReader;
foreach ($app->make(Router::class)->getRoutes() as $route) {
    if (! str_starts_with($route->uri(), 'api/')) {
        continue;
    }
    $name = $route->getName();
    $action = $route->getActionName();
    if ($action === 'Closure' || ! $name) {
        continue;
    }
    [$controller, $method] = array_pad(explode('@', $action, 2), 2, '__invoke');
    foreach ((new ReflectionMethod($controller, $method))->getParameters() as $parameter) {
        $type = $parameter->getType();
        if (! $type instanceof ReflectionNamedType || ! is_subclass_of($type->getName(), FormRequest::class)) {
            continue;
        }
        $read = static fn (array $defaults): array => $reader->fields($type->getName(), $defaults, $route->methods(), $route->parameterNames(), $name);
        $rules = $read($route->defaults);
        foreach ($route->wheres as $parameter => $pattern) {
            if (! preg_match('/^[a-z0-9_-]+(?:\\|[a-z0-9_-]+)+$/D', $pattern)) {
                continue;
            }
            foreach (explode('|', $pattern) as $value) {
                $variant = $read([$parameter => $value] + $route->defaults);
                if ($variant !== $rules && $variant) {
                    $variants[$name][$parameter][$value] = $variant;
                }
            }
        }
        if ($rules) {
            $routes[$name] = $rules;
        }
    }
}
ksort($routes);
$schemas = [];
$routeIds = [];
$intern = static function (array $rules) use (&$schemas): int {
    $record = json_encode($rules, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    return $schemas[$record] ??= count($schemas);
};
foreach ($routes as $name => $rules) {
    $routeIds[$name] = $intern($rules);
}
ksort($variants);
$variantIds = [];
foreach ($variants as $routeName => $parameters) {
    foreach ($parameters as $parameter => $values) {
        foreach ($values as $value => $rules) {
            $variantIds[$routeName][$parameter][$value] = $intern($rules);
        }
    }
}
$source = <<<'TS'
// Generated from Laravel route signatures and portable FormRequest constraints by php tools/validation/client-rules.php.
export interface FieldValidationRules {
    type?: 'string' | 'email' | 'url' | 'integer' | 'numeric' | 'array' | 'boolean' | 'date';
    required?: true;
    nullable?: true;
    accepted?: true;
    confirmed?: true;
    same?: string;
    min?: number;
    max?: number;
    minLength?: number;
    maxLength?: number;
    minItems?: number;
    maxItems?: number;
    minFileKiB?: number;
    maxFileKiB?: number;
    enum?: readonly (string | number)[];
    requiredIf?: { field: string; values: readonly (string | number | boolean)[] };
    requiredUnless?: { field: string; values: readonly (string | number | boolean)[] };
    requiredWith?: readonly string[];
    requiredWithout?: readonly string[];
}
type FormRules = Readonly<Record<string, FieldValidationRules>>;
TS;
$source .= "\n\nconst schemas: readonly FormRules[] = [\n    ".implode(",\n    ", array_keys($schemas)).",\n];\n";
$source .= "\nconst routes: Readonly<Record<string, number>> = ".json_encode($routeIds, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT).";\n";
$source .= "\nconst variants: Readonly<Record<string, Record<string, Record<string, number>>>> = ".json_encode((object) $variantIds, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT).";\n";
$source .= <<<'TS'

export function routeFieldRules(routeName?: string | null, params?: Readonly<Record<string, unknown>>): FormRules {
    if (!routeName) return {};
    if (params && Object.hasOwn(variants, routeName)) {
        for (const [parameter, choices] of Object.entries(variants[routeName])) {
            const value = params[parameter];
            if ((typeof value === 'string' || typeof value === 'number') && Object.hasOwn(choices, value)) return schemas[choices[value]];
        }
    }
    return Object.hasOwn(routes, routeName) ? schemas[routes[routeName]] : {};
}
TS;
$source .= "\n";
$file = $root.'/resources/js/generated/validationRules.ts';
if (in_array('--check', $argv, true)) {
    if (! is_file($file) || file_get_contents($file) !== $source) {
        fwrite(STDERR, "Обновите декларации полей командой php tools/validation/client-rules.php.\n");
        exit(1);
    }
} else {
    file_put_contents($file, $source);
}
echo 'Маршруты с декларативными ограничениями: '.count($routes).".\n";
