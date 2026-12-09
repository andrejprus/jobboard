<?php

declare(strict_types=1);

use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$root = dirname(__DIR__, 2);
$parser = (new ParserFactory)->createForNewestSupportedVersion();
$finder = new NodeFinder;
$traverser = new NodeTraverser(new NameResolver);
$checks = ['controller_inline' => 0, 'requests' => 0, 'fluent_requests' => 0, 'rules' => 0, 'standalone' => 0, 'unused_validation_classes' => 0];
$violations = [];
$declared = [];
$referenced = [];

$paths = new AppendIterator;
foreach (['app', 'routes', 'database/seeders', 'database/factories'] as $directory) {
    $paths->append(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS)));
}

foreach ($paths as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }
    $path = substr($file->getPathname(), strlen($root) + 1);
    $source = file_get_contents($file->getPathname());
    $isRequest = str_starts_with($path, 'app/Http/Requests/');
    $checks['requests'] += (int) ($isRequest && str_contains($source, 'extends '));
    $checks['fluent_requests'] += (int) ($isRequest && str_contains($source, 'HasFluentRules'));
    $checks['rules'] += (int) str_contains($source, 'implements ValidationRule');
    $checks['standalone'] += substr_count($source, 'RuleSet::from(') + substr_count($source, 'Validator::make(');
    $statements = $traverser->traverse($parser->parse($source) ?? []);
    foreach ($finder->findInstanceOf($statements, Name\FullyQualified::class) as $reference) {
        $referenced[strtolower($reference->toString())][$path] = true;
    }
    if ($isRequest || str_starts_with($path, 'app/Rules/')) {
        foreach ($finder->findInstanceOf($statements, Class_::class) as $class) {
            if (isset($class->namespacedName)) {
                $declared[strtolower($class->namespacedName->toString())] = $path;
            }
        }
    }
    if (! str_starts_with($path, 'app/Http/Controllers/')) {
        continue;
    }
    $calls = $finder->find($statements, static function (Node $node): bool {
        if ($node instanceof MethodCall) {
            return $node->name instanceof Identifier && in_array($node->name->toLowerString(), ['validate', 'validatewithbag'], true);
        }
        if ($node instanceof StaticCall) {
            return $node->class instanceof Name && $node->class->toLowerString() === 'illuminate\support\facades\validator'
                && $node->name instanceof Identifier && in_array($node->name->toLowerString(), ['make', 'validate'], true);
        }

        return $node instanceof FuncCall && $node->name instanceof Name && $node->name->toLowerString() === 'validator';
    });
    foreach ($calls as $call) {
        $checks['controller_inline']++;
        $violations[] = $path.':'.$call->getStartLine().' uses inline validation';
    }
}

foreach ($declared as $type => $path) {
    if (array_diff_key($referenced[$type] ?? [], [$path => true]) === []) {
        $checks['unused_validation_classes']++;
        $violations[] = $path.' has no class reference outside its file';
    }
}

echo json_encode($checks, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT).PHP_EOL;
if ($violations !== []) {
    fwrite(STDERR, "Validation architecture violations:\n".implode("\n", $violations).PHP_EOL);
    exit(1);
}

echo "Validation architecture verified\n";
