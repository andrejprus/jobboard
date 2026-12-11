<?php

use App\Support\Settings\Theme\ThemeContrast;
use App\Support\Settings\Theme\ThemePalette;
use App\Support\Settings\Theme\ThemeTypography;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

preg_match_all('/--ui-color-([a-z-]+):\s*(#[0-9a-f]{6});/i', file_get_contents($root.'/resources/scss/themes/_light.scss'), $declarations, PREG_SET_ORDER);
$stylesheet = [];
foreach ($declarations as [, $role, $value]) {
    $stylesheet[$role] = strtoupper($value);
}
$dataset = json_decode(file_get_contents(database_path(ThemePalette::INITIAL_DATASET)), true, flags: JSON_THROW_ON_ERROR);
$palette = ThemePalette::resolve();
$editable = $palette->tokens();
$missing = array_values(array_diff(ThemePalette::EDITABLE, array_keys($editable)));
$differences = array_keys(array_diff_assoc($dataset, $stylesheet) + array_diff_assoc($stylesheet, $dataset));
$typography = file_get_contents($root.'/resources/scss/_tokens.scss');
$typographyTheme = file_get_contents($root.'/resources/scss/_theme.scss');
$unconnectedTypography = [];
foreach (ThemeTypography::FONTS as $name => $property) {
    if (! str_contains($typography, $property.': var('.$property.'-default);')
        || ! str_contains($typographyTheme, 'var('.$property.');')) {
        $unconnectedTypography[] = $name;
    }
}
$errors = [];
if ($missing === [] && $differences === []) {
    try {
        (new ThemeContrast)->validate($palette);
    } catch (ValidationException $error) {
        $errors = $error->errors();
    }
}

echo json_encode([
    'editable_colors' => count($editable),
    'stylesheet_colors' => count($stylesheet),
    'unconfigured_editable_colors' => $missing,
    'differing_defaults' => $differences,
    'contrast_violations' => $errors,
    'editable_heading_sizes' => count(array_filter(array_keys(ThemeTypography::FONTS), fn (string $role): bool => str_ends_with($role, '_heading'))),
    'unconnected_heading_sizes' => array_values(array_filter($unconnectedTypography, fn (string $role): bool => str_ends_with($role, '_heading'))),
    'editable_typography_sizes' => count(ThemeTypography::FONTS),
    'unconnected_typography_sizes' => $unconnectedTypography,
], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE).PHP_EOL;
if ($missing !== [] || $differences !== [] || $errors !== [] || $unconnectedTypography !== []) {
    exit(1);
}
echo 'PLATFORM THEME VERIFIED'.PHP_EOL;
