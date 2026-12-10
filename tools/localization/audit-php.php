<?php

declare(strict_types=1);

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Scalar;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\Parser;
use PhpParser\ParserFactory;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$root = realpath($argv[1] ?? dirname(__DIR__, 2));
if ($root === false) {
    fwrite(STDERR, "Project directory does not exist.\n");
    exit(1);
}

$parser = (new ParserFactory)->createForNewestSupportedVersion();
$finder = new NodeFinder;
$errors = [];
$findings = [];
$catalogs = [];
$usedKeys = [];
$dynamicPrefixes = [];

function sourceFiles(string $directory): iterable
{
    if (! is_dir($directory)) {
        return;
    }

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->isFile() && $file->getExtension() === 'php') {
            yield $file->getPathname();
        }
    }
}

function relativePath(string $file, string $root): string
{
    return str_replace(DIRECTORY_SEPARATOR, '/', substr($file, strlen($root) + 1));
}

function catalogEntries(Expr\Array_ $array, string $prefix, string $file, array &$messages, array &$errors, array &$findings): void
{
    $seen = [];
    foreach ($array->items as $item) {
        if (! $item || ! ($item->key instanceof Scalar\String_ || $item->key instanceof Scalar\Int_)) {
            $findings[] = ['code' => 'dynamic-catalog-entry', 'source' => 'php', 'file' => $file, 'line' => $array->getStartLine(), 'key' => $prefix];

            continue;
        }
        $key = $prefix.'.'.$item->key->value;
        $line = $item->getStartLine();
        if (isset($seen[$key]) || array_key_exists($key, $messages)) {
            $errors[] = ['code' => 'duplicate-key', 'source' => 'php', 'file' => $file, 'line' => $line, 'key' => $key];
        }
        $seen[$key] = true;
        if ($item->value instanceof Expr\Array_) {
            catalogEntries($item->value, $key, $file, $messages, $errors, $findings);
        } elseif ($item->value instanceof Scalar\String_) {
            $messages[$key] = $item->value->value;
            if (trim($messages[$key]) === '') {
                $errors[] = ['code' => 'invalid-message', 'source' => 'php', 'file' => $file, 'line' => $line, 'key' => $key];
            }
        } else {
            $findings[] = ['code' => 'dynamic-catalog-entry', 'source' => 'php', 'file' => $file, 'line' => $line, 'key' => $key];
        }
    }
}

function readCatalog(Parser $parser, string $path, string $displayPath, array &$messages, array &$errors, array &$findings): void
{
    $nodes = $parser->parse(file_get_contents($path));
    foreach ($nodes as $node) {
        if ($node instanceof Stmt\Return_ && $node->expr instanceof Expr\Array_) {
            catalogEntries($node->expr, pathinfo($path, PATHINFO_FILENAME), $displayPath, $messages, $errors, $findings);

            return;
        }
    }
    $findings[] = ['code' => 'dynamic-catalog', 'source' => 'php', 'file' => $displayPath];
}

foreach (glob($root.'/lang/*', GLOB_ONLYDIR) as $directory) {
    $locale = basename($directory);
    $messages = [];
    foreach (glob($directory.'/*.php') as $path) {
        readCatalog($parser, $path, relativePath($path, $root), $messages, $errors, $findings);
    }
    $catalogs[$locale] = $messages;
}

if (in_array('--catalogs-only', $argv, true)) {
    echo json_encode(compact('catalogs', 'errors', 'findings'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), "\n";

    exit(0);
}

$english = $catalogs['en'] ?? [];
$frameworkKeys = [];
foreach (glob(dirname(__DIR__, 2).'/vendor/laravel/framework/src/Illuminate/Translation/lang/en/*.php') as $path) {
    readCatalog($parser, $path, 'vendor/laravel/framework/src/Illuminate/Translation/lang/en/'.basename($path), $frameworkKeys, $errors, $findings);
}
$known = $english + $frameworkKeys;

function translationArgument(Node $node): ?Expr
{
    if ($node instanceof Expr\FuncCall && $node->name instanceof Node\Name
        && in_array(strtolower($node->name->toString()), ['__', 'trans', 'trans_choice'], true)) {
        return $node->args[0]->value ?? null;
    }
    if ($node instanceof Expr\StaticCall && $node->class instanceof Node\Name && $node->name instanceof Node\Identifier
        && in_array($node->class->getLast(), ['Lang', 'Translator'], true)
        && in_array($node->name->toString(), ['get', 'choice'], true)) {
        return $node->args[0]->value ?? null;
    }

    return null;
}

function inspectReference(string $key, string $file, int $line, array $known, array &$usedKeys, array &$errors, array &$findings): void
{
    if (isset($known[$key])) {
        $usedKeys[$key][] = ['file' => $file, 'line' => $line, 'kind' => 'static'];
    } elseif (preg_match('/^[\w-]+::[a-z][\w-]*(?:\.[\w-]+)+$/D', $key)) {
        $usedKeys[$key][] = ['file' => $file, 'line' => $line, 'kind' => 'static'];
        $findings[] = ['code' => 'vendor-reference', 'source' => 'php', 'file' => $file, 'line' => $line, 'key' => $key];
    } elseif (preg_match('/^[a-z][\w-]*(?:\.[\w-]+)+$/D', $key)) {
        $members = array_filter(array_keys($known), static fn (string $entry) => str_starts_with($entry, $key.'.'));
        if ($members === []) {
            $errors[] = ['code' => 'unknown-reference', 'source' => 'php', 'file' => $file, 'line' => $line, 'key' => $key];
        }
        foreach ($members as $member) {
            $usedKeys[$member][] = ['file' => $file, 'line' => $line, 'kind' => 'group'];
        }
    } elseif (preg_match('/\p{L}{2}/u', $key)) {
        $errors[] = ['code' => 'literal-key', 'source' => 'php', 'file' => $file, 'line' => $line, 'value' => $key];
    }
}

function translationPattern(Node $expression): string
{
    if ($expression instanceof Scalar\String_ || $expression instanceof Node\InterpolatedStringPart) {
        return $expression->value;
    }
    if ($expression instanceof Expr\BinaryOp\Concat) {
        return translationPattern($expression->left).translationPattern($expression->right);
    }
    if ($expression instanceof Scalar\InterpolatedString) {
        return implode('', array_map(translationPattern(...), $expression->parts));
    }

    return '*';
}

function literalOutput(Node $node): ?Scalar\String_
{
    if ($node instanceof Expr\FuncCall && $node->name instanceof Node\Name
        && in_array(strtolower($node->name->toString()), ['abort', 'abort_if', 'abort_unless'], true)) {
        $index = $node->name->toString() === 'abort' ? 1 : 2;
        $message = $node->args[$index]->value ?? null;

        return $message instanceof Scalar\String_ ? $message : null;
    }
    if ($node instanceof Expr\MethodCall && $node->name instanceof Node\Identifier
        && in_array($node->name->toString(), ['subject', 'greeting', 'line'], true)) {
        $message = $node->args[0]->value ?? null;

        return $message instanceof Scalar\String_ ? $message : null;
    }

    return null;
}

foreach ([$root.'/app', $root.'/routes'] as $directory) {
    foreach (sourceFiles($directory) as $path) {
        $file = relativePath($path, $root);
        $nodes = $parser->parse(file_get_contents($path));
        $calls = $finder->find($nodes, static fn (Node $node) => $node instanceof Expr\FuncCall
            || $node instanceof Expr\StaticCall || $node instanceof Expr\MethodCall);
        foreach ($calls as $call) {
            $key = translationArgument($call);
            if ($key instanceof Scalar\String_) {
                inspectReference($key->value, $file, $key->getStartLine(), $known, $usedKeys, $errors, $findings);
            } elseif ($key !== null) {
                $pattern = translationPattern($key);
                $prefix = explode('*', $pattern, 2)[0];
                if ($prefix !== '') {
                    $dynamicPrefixes[$prefix] = true;
                }
                $findings[] = ['code' => 'dynamic-reference', 'source' => 'php', 'file' => $file, 'line' => $key->getStartLine(), 'pattern' => $pattern];
            }

            $literal = literalOutput($call);
            if ($literal !== null && preg_match('/\p{L}{2}/u', $literal->value)) {
                $findings[] = ['code' => 'display-literal', 'source' => 'php', 'file' => $file, 'line' => $literal->getStartLine(), 'value' => $literal->value];
            }
        }
    }
}

foreach (sourceFiles($root.'/resources/views') as $path) {
    if (! str_ends_with($path, '.blade.php')) {
        continue;
    }
    $file = relativePath($path, $root);
    $contents = file_get_contents($path);
    preg_match_all('/(?:\b(?:__|trans|trans_choice)|@(?:lang|choice))\(\s*([\'"])((?:[\w-]+::)?[\w.-]+)\1/', $contents, $matches, PREG_OFFSET_CAPTURE);
    foreach ($matches[2] as [$key, $offset]) {
        $line = substr_count(substr($contents, 0, $offset), "\n") + 1;
        inspectReference($key, $file, $line, $known, $usedKeys, $errors, $findings);
    }
    $markup = preg_replace_callback('~\{\{.*?\}\}|\{!!.*?!!\}~s', static fn (array $match) => preg_replace('/[^\r\n]/', ' ', $match[0]), $contents);
    preg_match_all('/>([^<{}@]*\p{L}{2}[^<{}@]*)</u', $markup, $matches, PREG_OFFSET_CAPTURE);
    foreach ($matches[1] as [$value, $offset]) {
        $line = substr_count(substr($contents, 0, $offset), "\n") + 1;
        $findings[] = ['code' => 'display-literal', 'source' => 'blade', 'file' => $file, 'line' => $line, 'value' => trim($value)];
    }
}

foreach ($english as $key => $_message) {
    if (! isset($usedKeys[$key]) && ! array_any($dynamicPrefixes, static fn (true $_value, string $prefix) => str_starts_with($key, $prefix))) {
        $findings[] = ['code' => 'unused-candidate', 'source' => 'php', 'key' => $key];
    }
}

$references = $usedKeys;
echo json_encode(compact('catalogs', 'errors', 'findings', 'references'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), "\n";
