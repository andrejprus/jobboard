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

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
require __DIR__.'/ConstObjectTransformer.php';

$locale = getenv('APP_LOCALE') ?: 'en';
$locale = preg_match('/\A'.ManagedLanguage::CODE.'\z/', $locale) ? $locale : 'en';
$translator = new Translator(new FileLoader(new Filesystem, $root.'/lang'), $locale);
$translator->setFallback('en');

$destination = $root.'/resources/js/generated/enums/index.ts';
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

$output = "// Сгенерировано командой php tools/enums/generate.php.\n\n"
    .$writer->output($types->all(), $types)[0]->contents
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
$unclassified = $registry->unclassified($root.'/app/Enums');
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

if (in_array('--check', $argv, true)) {
    if (! is_file($destination) || file_get_contents($destination) !== $output) {
        fwrite(STDERR, $translator->get('console.enum_sync.outdated').PHP_EOL);
        exit(1);
    }
    echo $translator->get('console.enum_sync.current').PHP_EOL;
    exit;
}

if (! is_dir(dirname($destination))) {
    mkdir(dirname($destination), 0755, true);
}
if (file_put_contents($destination, $output, LOCK_EX) === false) {
    exit(1);
}
echo $translator->get('console.enum_sync.generated').PHP_EOL;
