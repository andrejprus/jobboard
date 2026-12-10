<?php

declare(strict_types=1);

use App\Enums\Localization\PublicEnumGroup;
use App\Enums\Applications\ApplicationStatus;
use App\Enums\Interviews\InterviewStatus;
use Spatie\TypeScriptTransformer\TypeScriptTransformer;
use Spatie\TypeScriptTransformer\TypeScriptTransformerConfigFactory;
use Spatie\TypeScriptTransformer\Writers\FlatModuleWriter;

$root = dirname(__DIR__, 2);
require $root.'/vendor/autoload.php';
require __DIR__.'/ConstObjectTransformer.php';

$destination = $root.'/resources/js/generated/enums/index.ts';
$writer = new FlatModuleWriter('index.ts');
$transformer = TypeScriptTransformer::create(TypeScriptTransformerConfigFactory::create()
    ->outputDirectory($root.'/resources/js')
    ->transformDirectories($root.'/app/Enums')
    ->transformer(new ConstObjectTransformer())
    ->writer($writer));
[$types] = $transformer->resolveState();
$names = array_map(static fn ($type) => $type->getName(), $types->all());
if ($names === [] || count($names) !== count(array_unique($names))) {
    fwrite(STDERR, "Enum export names must be nonempty and unique.\n");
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

foreach (glob($root.'/lang/*', GLOB_ONLYDIR) as $directory) {
    $file = $directory.'/enums.php';
    $catalog = is_file($file) ? require $file : [];
    foreach (PublicEnumGroup::cases() as $group) {
        foreach ($group->choices() as $case) {
            $label = $catalog[$group->value][strtolower((string) $case->value)] ?? null;
            if (! is_string($label) || trim($label) === '') {
                fwrite(STDERR, basename($directory).': missing '.$group->translationKey($case)."\n");
                exit(1);
            }
        }
    }
}

if (in_array('--check', $argv, true)) {
    if (! is_file($destination) || file_get_contents($destination) !== $output) {
        fwrite(STDERR, "Run php tools/enums/generate.php to update TypeScript.\n");
        exit(1);
    }
    echo "Enum TypeScript is current\n";
    exit;
}

if (! is_dir(dirname($destination))) {
    mkdir(dirname($destination), 0755, true);
}
if (file_put_contents($destination, $output, LOCK_EX) === false) {
    exit(1);
}
echo "Enum TypeScript generated\n";
