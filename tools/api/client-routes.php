<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Routing\Router;

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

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
    $names[$identifier] = "export const {$identifier} = ({$args}) => {$value} as const;";
}
ksort($names);
$source = <<<'TS'
// Сгенерировано командой php tools/api/client-routes.php из именованных маршрутов Laravel.
type RouteKey = number | string;

function segment(value: RouteKey): string {
    return encodeURIComponent(value);
}

TS;
$source .= "\n".implode("\n", $names)."\n";
$target = $root.'/resources/js/generated/apiRoutes.ts';
if (in_array('--check', $argv, true)) {
    if (! is_file($target) || file_get_contents($target) !== $source) {
        fwrite(STDERR, "Обновите маршруты командой php tools/api/client-routes.php.\n");
        exit(1);
    }
} else {
    file_put_contents($target, $source);
}
echo "Именованные маршруты API сверены.\n";
