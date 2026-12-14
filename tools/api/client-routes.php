<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Routing\Router;

$check = require __DIR__.'/check-mode.php';
$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$groups = [];
$names = [];
foreach ($app->make(Router::class)->getRoutes() as $route) {
    $uri = $route->uri();
    $name = $route->getName();
    if (! str_starts_with($uri, 'api/') && $name !== 'sanctum.csrf-cookie') {
        continue;
    }
    if ($name === null) {
        throw new RuntimeException("Маршрут без имени: {$uri}");
    }
    $identifier = preg_replace_callback('/[.-]([a-z0-9])/', static fn ($part) => strtoupper($part[1]), $name);
    if (! preg_match('/^[a-zA-Z][a-zA-Z0-9]*$/D', $identifier) || isset($names[$identifier])) {
        throw new RuntimeException("Неоднозначное имя функции маршрута: {$name}");
    }
    $parameters = $route->parameterNames();
    $path = '/'.(str_starts_with($uri, 'api/') ? substr($uri, 4) : $uri);
    foreach ($parameters as $key) {
        if (! preg_match('/^[a-zA-Z_]\w*$/D', $key) || ! str_contains($path, '{'.$key.'}')) {
            throw new RuntimeException("Проверьте параметр {$key} маршрута {$name}");
        }
        $path = str_replace('{'.$key.'}', '${segment('.$key.')}', $path);
    }
    $args = implode(', ', array_map(static fn ($key) => "{$key}: RouteKey", $parameters));
    $value = $parameters ? "`{$path}`" : "'{$path}'";
    $names[$identifier] = true;
    $parts = explode('.', $name);
    $group = $parts[0] === 'audience' ? $parts[1] : $parts[0];
    $groups[$group][$identifier] = "export const {$identifier} = ({$args}) => {$value} as const;";
}
ksort($groups);
$directory = $root.'/resources/js/generated';
$header = "// Сгенерировано командой php tools/api/client-routes.php из именованных маршрутов Laravel.\n";
$outputs = [];
$exports = [];
foreach ($groups as $group => $routes) {
    ksort($routes);
    $body = implode("\n", $routes)."\n";
    $helpers = str_contains($body, ': RouteKey') ? "import { segment, type RouteKey } from './segment';\n\n" : '';
    $outputs["apiRoutes/{$group}.ts"] = $header.$helpers.$body;
    $exports[] = "export * from './apiRoutes/{$group}';";
}
$outputs['apiRoutes/segment.ts'] = $header."export type RouteKey = number | string;\n\nexport function segment(value: RouteKey): string {\n    return encodeURIComponent(value);\n}\n";
$outputs['apiRoutes.ts'] = $header.implode("\n", $exports)."\n";
if (! $check && ! is_dir($directory.'/apiRoutes')) {
    mkdir($directory.'/apiRoutes', 0777, true);
}
foreach ($outputs as $relative => $source) {
    $target = $directory.'/'.$relative;
    if ($check) {
        if (! is_file($target) || file_get_contents($target) !== $source) {
            fwrite(STDERR, "Обновите маршруты командой php tools/api/client-routes.php.\n");
            exit(1);
        }
    } else {
        file_put_contents($target, $source);
    }
}
echo "Именованные маршруты API сверены.\n";
