<?php

declare(strict_types=1);

use App\Enums\Applications\ApplicationStatus;
use App\Enums\Interviews\InterviewStatus;
use App\Enums\Localization\PublicEnumGroup;
use App\Enums\TranslationManagement\TranslationStatus;
use App\Enums\TranslationManagement\TranslationTransition;
use App\Services\Localization\EnumTranslationRegistry;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Translation\FileLoader;
use Illuminate\Translation\Translator;
use Spatie\TypeScriptTransformer\TypeScriptTransformer;
use Spatie\TypeScriptTransformer\TypeScriptTransformerConfigFactory;
use Spatie\TypeScriptTransformer\Writers\FlatModuleWriter;

$check = require dirname(__DIR__).'/api/check-mode.php';
$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
require __DIR__.'/ConstObjectTransformer.php';

$locale = getenv('APP_LOCALE') ?: 'en';
$locale = preg_match('/\A'.ManagedLanguage::CODE.'\z/', $locale) ? $locale : 'en';
$translator = new Translator(new FileLoader(new Filesystem, $root.'/lang'), $locale);
$translator->setFallback('en');

$destination = $root.'/resources/js/generated/enums';
$writer = new FlatModuleWriter('index.ts');
$transformer = TypeScriptTransformer::create(TypeScriptTransformerConfigFactory::create()
    ->outputDirectory($root.'/resources/js')
    ->transformDirectories($root.'/app/Enums')
    ->transformer(new ConstObjectTransformer)
    ->writer($writer));
[$types] = $transformer->resolveState();
$names = array_map(static fn ($type) => $type->getName(), $types->all());
if ($names === [] || count($names) !== count(array_unique($names))) {
    fwrite(STDERR, $translator->get('console.enum_sync.invalid_names').PHP_EOL);
    exit(1);
}

$header = "// Сгенерировано командой php tools/enums/generate.php.\n\n";
$bootstrapNames = ['LocaleDirection', 'TranslationPermission'];
$bootstrapTypes = array_values(array_filter($types->all(), static fn ($type) => in_array($type->getName(), $bootstrapNames, true)));
$featureTypes = array_values(array_filter($types->all(), static fn ($type) => ! in_array($type->getName(), $bootstrapNames, true)));
$bootstrapWriter = new FlatModuleWriter('bootstrap.ts');
$bootstrap = $header.$bootstrapWriter->output($bootstrapTypes, $types)[0]->contents;
$output = $header
    ."import { TranslationPermission } from './bootstrap.ts';\n"
    ."export { LocaleDirection, TranslationPermission } from './bootstrap.ts';\n\n"
    .$writer->output($featureTypes, $types)[0]->contents
    ."export const publicEnumChoices = {\n";
foreach (PublicEnumGroup::cases() as $group) {
    $cases = array_map(static function (BackedEnum $case): string {
        $name = (new ReflectionEnum($case))->getShortName();

        return "{$name}.{$case->name}";
    }, $group->choices());
    $output .= "    [PublicEnumGroup.{$group->name}]: [".implode(', ', $cases)."],\n";
}
$output .= "} as const;\n";
foreach ([
    'ApplicationStatusPipeline' => ApplicationStatus::PIPELINE,
    'InterviewStatusUpcoming' => InterviewStatus::UPCOMING,
] as $name => $cases) {
    $members = array_map(static fn (BackedEnum $case) => (new ReflectionEnum($case))->getShortName().'.'.$case->name, $cases);
    $output .= "\nexport const {$name} = [".implode(', ', $members)."] as const;\n";
}

$output .= "\nexport const translationTransitions = {\n";
foreach (TranslationTransition::cases() as $transition) {
    $permission = $transition->permission()->name;
    $statuses = array_filter(TranslationStatus::cases(), static fn ($status) => $status->can($transition));
    $members = array_map(static fn ($status): string => 'TranslationStatus.'.$status->name, $statuses);
    $output .= "    [TranslationTransition.{$transition->name}]: { permission: TranslationPermission.{$permission}, statuses: [".implode(', ', $members)."] },\n";
}
$output .= "} as const;\n";

$registry = new EnumTranslationRegistry(require $root.'/config/enum-translations.php');
$unclassified = $registry->unclassified($root.'/app');
$missing = $registry->missingInstalledLabels($root.'/lang');
foreach ($unclassified as $class) {
    fwrite(STDERR, $translator->get('console.enums.unclassified', ['class' => $class]).PHP_EOL);
}
foreach ($missing as $locale => $keys) {
    foreach ($keys as $key) {
        fwrite(STDERR, $translator->get('console.enums.missing', ['locale' => $locale, 'key' => $key]).PHP_EOL);
    }
}
if ($unclassified !== [] || $missing !== []) {
    exit(1);
}

$files = ['index.ts' => $output, 'bootstrap.ts' => $bootstrap];
if ($check) {
    foreach ($files as $file => $contents) {
        $path = $destination.'/'.$file;
        if (! is_file($path) || file_get_contents($path) !== $contents) {
            fwrite(STDERR, $translator->get('console.enum_sync.outdated').PHP_EOL);
            exit(1);
        }
    }
    echo $translator->get('console.enum_sync.current').PHP_EOL;
    exit;
}

if (! is_dir($destination)) {
    mkdir($destination, 0755, true);
}
foreach ($files as $file => $contents) {
    if (file_put_contents($destination.'/'.$file, $contents, LOCK_EX) === false) {
        exit(1);
    }
}
echo $translator->get('console.enum_sync.generated').PHP_EOL;
