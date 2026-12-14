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

$arguments = $_SERVER['argv'] ?? [];
$root = realpath($arguments[1] ?? dirname(__DIR__, 2));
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
    if (is_file($directory)) {
        yield $directory;

        return;
    }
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
        if (! ($item->key instanceof Scalar\String_ || $item->key instanceof Scalar\Int_)) {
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

if (in_array('--catalogs-only', $arguments, true)) {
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
        && in_array($node->name->toString(), ['get', 'string', 'choice'], true)) {
        return $node->args[0]->value ?? null;
    }
    if ($node instanceof Expr\MethodCall && $node->name instanceof Node\Identifier && $node->name->toString() === 'translate'
        && $node->var instanceof Expr\FuncCall && $node->var->name instanceof Expr\Variable && $node->var->name->name === 'fail') {
        return $node->var->args[0]->value ?? null;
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

/** @return iterable<Scalar\String_|Node\InterpolatedStringPart> */
function displayStrings(?Expr $expression): iterable
{
    if ($expression instanceof Scalar\String_) {
        yield $expression;
    } elseif ($expression instanceof Expr\Array_) {
        foreach ($expression->items as $item) {
            yield from displayStrings($item->value);
        }
    } elseif ($expression instanceof Scalar\InterpolatedString) {
        foreach ($expression->parts as $part) {
            if ($part instanceof Node\InterpolatedStringPart) {
                yield $part;
            }
        }
    } elseif ($expression instanceof Expr\BinaryOp\Concat) {
        yield from displayStrings($expression->left);
        yield from displayStrings($expression->right);
    } elseif ($expression instanceof Expr\Ternary) {
        yield from displayStrings($expression->if ?? $expression->cond);
        yield from displayStrings($expression->else);
    } elseif ($expression instanceof Expr\BinaryOp\Coalesce) {
        yield from displayStrings($expression->left);
        yield from displayStrings($expression->right);
    } elseif ($expression instanceof Expr\Match_) {
        foreach ($expression->arms as $arm) {
            yield from displayStrings($arm->body);
        }
    }
}

function hasDisplayText(string $value): bool
{
    return preg_match('/\p{L}{2}/u', $value) === 1
        && preg_match('~^(?:[\p{Lu}\d ./_-]+|[a-z][\w-]*(?:\.[\w-]+)+)$~uD', $value) !== 1;
}

function reportDisplay(?Expr $expression, string $file, array &$errors): void
{
    foreach (displayStrings($expression) as $literal) {
        $value = trim($literal->value);
        if (hasDisplayText($value)) {
            $errors[] = ['code' => 'display-literal', 'source' => 'php', 'file' => $file, 'line' => $literal->getStartLine(), 'value' => $value];
        }
    }
}

function reportDisplayFields(Expr\Array_ $fields, string $file, array &$errors, array $keys): void
{
    foreach ($fields->items as $item) {
        if ($item->value instanceof Expr\Array_) {
            reportDisplayFields($item->value, $file, $errors, $keys);
        } elseif ($item->key instanceof Scalar\String_ && in_array($item->key->value, $keys, true)) {
            reportDisplay($item->value, $file, $errors);
        }
    }
}

function outputExpression(Node $node, bool $console): ?Expr
{
    if ($node instanceof Expr\FuncCall && $node->name instanceof Expr\Variable && $node->name->name === 'fail') {
        $argument = $node->args[0]->value ?? null;

        return $argument instanceof Expr\BinaryOp\Concat && preg_match('/^[a-z][\w-]*(?:\.[\w-]+)*\.\*$/D', translationPattern($argument))
            ? null : $argument;
    }
    if ($node instanceof Expr\StaticCall && $node->class instanceof Node\Name
        && $node->class->getLast() === 'ValidationException'
        && $node->name instanceof Node\Identifier && $node->name->toString() === 'withMessages') {
        return $node->args[0]->value ?? null;
    }
    if ($node instanceof Expr\FuncCall && $node->name instanceof Node\Name
        && in_array(strtolower($node->name->toString()), ['abort', 'abort_if', 'abort_unless'], true)) {
        $index = $node->name->toString() === 'abort' ? 1 : 2;

        return $node->args[$index]->value ?? null;
    }
    if ($node instanceof Expr\Exit_) {
        return $node->expr;
    }
    if ($node instanceof Expr\New_ && $node->class instanceof Node\Name) {
        $class = $node->class->getLast();
        if ($class === 'MessageResource' || str_ends_with($class, 'HttpException')) {
            $index = in_array($class, ['HttpException', 'MethodNotAllowedHttpException'], true) ? 1 : 0;

            return $node->args[$index]->value ?? null;
        }
    }
    if ($node instanceof Expr\MethodCall && $node->name instanceof Node\Identifier) {
        $method = $node->name->toString();
        if (in_array($method, ['subject', 'greeting', 'line', 'salutation'], true)
            || ($console && in_array($method, ['info', 'warn', 'error', 'comment', 'alert', 'ask', 'secret', 'confirm', 'choice', 'purpose', 'setDescription', 'setHelp'], true))) {
            return $node->args[0]->value ?? null;
        }
    }

    return null;
}

foreach ([$root.'/app', $root.'/routes', $root.'/config', $root.'/bootstrap', $root.'/public/index.php', $root.'/tools/enums/generate.php'] as $directory) {
    foreach (sourceFiles($directory) as $path) {
        $file = relativePath($path, $root);
        $nodes = $parser->parse(file_get_contents($path));
        $console = str_starts_with($file, 'app/Console/') || $file === 'routes/console.php';
        $calls = $finder->find($nodes, static fn (Node $node) => $node instanceof Expr\FuncCall
            || $node instanceof Expr\StaticCall || $node instanceof Expr\MethodCall || $node instanceof Expr\Exit_ || $node instanceof Expr\New_);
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

            reportDisplay(outputExpression($call, $console), $file, $errors);
            if ($call instanceof Expr\MethodCall && $call->name instanceof Node\Identifier
                && $call->name->toString() === 'action' && isset($call->args[1])) {
                reportDisplay($call->args[0]->value, $file, $errors);
            }
            if (($call instanceof Expr\MethodCall || $call instanceof Expr\StaticCall) && $call->name instanceof Node\Identifier
                && $call->name->toString() === 'json' && ($call->args[0]->value ?? null) instanceof Expr\Array_) {
                reportDisplayFields($call->args[0]->value, $file, $errors, ['message', 'detail', 'title', 'description']);
            }
        }
        if ($console) {
            foreach ($finder->findInstanceOf($nodes, Stmt\Property::class) as $property) {
                foreach ($property->props as $item) {
                    $name = $item->name->toString();
                    if (in_array($name, ['description', 'help'], true)) {
                        reportDisplay($item->default, $file, $errors);
                    } elseif ($name === 'signature' && $item->default instanceof Scalar\String_) {
                        preg_match_all('/\{[^}\r\n]*?\s:\s+([^}]+)\}/', $item->default->value, $help);
                        foreach ($help[1] as $message) {
                            $errors[] = ['code' => 'display-literal', 'source' => 'php', 'file' => $file, 'line' => $item->default->getStartLine(), 'value' => trim($message)];
                        }
                    }
                }
            }
        }
        if (str_starts_with($file, 'config/')) {
            foreach ($finder->findInstanceOf($nodes, Stmt\Return_::class) as $return) {
                if ($return->expr instanceof Expr\Array_) {
                    reportDisplayFields($return->expr, $file, $errors, ['label', 'title', 'description', 'message', 'help', 'placeholder']);
                }
            }
            if ($file === 'config/enum-translations.php') {
                foreach ($finder->findInstanceOf($nodes, Expr\ArrayItem::class) as $item) {
                    if (($item->key->value ?? null) !== 'technical' || ! $item->value instanceof Expr\Array_) {
                        continue;
                    }
                    foreach ($item->value->items as $entry) {
                        if ($entry->value instanceof Scalar\String_ && ! preg_match('/^[a-z][a-z0-9_]*$/D', $entry->value->value)) {
                            reportDisplay($entry->value, $file, $errors);
                        }
                    }
                }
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
    $markup = preg_replace_callback(
        '~\{\{.*?\}\}|\{!!.*?!!\}|<\?.*?\?>|@php\b.*?@endphp|@\w+\s*(\((?:[^()]++|(?1))*\))~s',
        static fn (array $match): string => preg_replace('/[^\r\n]/', ' ', $match[0]),
        $contents,
    );
    // A quoted Blade component attribute may contain PHP arrows. Only the tag's final > starts visible text.
    $markup = preg_replace_callback(
        <<<'REGEX'
~<[a-zA-Z][\w:.-]*(?:[^<>"']++|"[^"]*"|'[^']*')*>~s
REGEX,
        static fn (array $match): string => substr(str_replace('>', ' ', $match[0]), 0, -1).'>',
        $markup,
    );
    preg_match_all('/>([^<{}@]*\p{L}{2}[^<{}@]*)</u', $markup, $matches, PREG_OFFSET_CAPTURE);
    foreach ($matches[1] as [$value, $offset]) {
        $line = substr_count(substr($contents, 0, $offset), "\n") + 1;
        if (hasDisplayText(trim($value))) {
            $errors[] = ['code' => 'display-literal', 'source' => 'blade', 'file' => $file, 'line' => $line, 'value' => trim($value)];
        }
    }
}

foreach ($english as $key => $_message) {
    if (! isset($usedKeys[$key]) && ! array_any($dynamicPrefixes, static fn (true $_value, string $prefix) => str_starts_with($key, $prefix))) {
        $findings[] = ['code' => 'unused-candidate', 'source' => 'php', 'key' => $key];
    }
}

$references = $usedKeys;
echo json_encode(compact('catalogs', 'errors', 'findings', 'references'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), "\n";
