<?php

declare(strict_types=1);

namespace JobBoard\Architecture;

use FilesystemIterator;
use InvalidArgumentException;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\Parser;
use PhpParser\ParserFactory;
use PhpParser\PrettyPrinter\Standard;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;

/**
 * Inspect explicit Laravel API boundaries without booting the app.
 * Values are followed within one method. Arbitrary service calls and possible lazy loads
 * need separate integration tests.
 */
final class BackendArchitecture
{
    private const MODEL = 'model';

    private const BUILDERS = ['model-query', 'table-query'];

    private const COLLECTIONS = ['models', 'rows', 'values'];

    private const RAW_ELOQUENT = ['model', 'model-query', 'models', 'model-page', 'model-array'];

    private const FIRST = ['first', 'firstorfail', 'findorfail', 'findsole', 'sole', 'firstwhere'];

    private const MODEL_WRITES = ['save', 'saveorfail', 'savequietly', 'update', 'updatequietly', 'delete', 'deletequietly', 'forcedelete',
        'restore', 'increment', 'decrement', 'touch', 'push', 'create', 'insert', 'upsert', 'createquietly', 'firstorcreate',
        'updateorcreate', 'attach', 'detach', 'sync', 'toggle', 'associate', 'dissociate'];

    private const VALIDATION = ['validate', 'validatewithbag', 'validateresolved'];

    private const QUERY_STEPS = ['query', 'newquery', 'select', 'addselect', 'selectraw', 'with', 'without', 'withonly', 'withcount',
        'withsum', 'withmin', 'withmax', 'withavg', 'withexists', 'distinct', 'orderby', 'orderbydesc', 'orderbyraw', 'orderbypivot',
        'reorder', 'latest', 'oldest', 'inrandomorder', 'offset', 'skip', 'groupby', 'groupbyraw', 'having', 'havingraw', 'join',
        'leftjoin', 'leftjoinsub', 'rightjoin', 'when', 'unless', 'tap', 'ofmany', 'onlytrashed', 'withtrashed', 'withoutglobalscope',
        'withoutglobalscopes', 'lockforupdate', 'sharedlock', 'union', 'unionall', 'tobase', 'forpage', 'limit', 'take'];

    private const COLLECTION_STEPS = ['filter', 'reject', 'sort', 'sortby', 'sortbydesc', 'unique', 'flatten', 'values', 'keys', 'reverse',
        'slice', 'skip', 'take', 'only', 'except', 'chunk', 'groupby', 'each', 'tap', 'map', 'flatmap', 'mapwithkeys', 'toarray',
        'jsonserialize', 'tojson', 'all', 'pluck', 'through'];

    private readonly Parser $parser;

    private readonly Standard $printer;

    private readonly NodeFinder $finder;

    private array $findings = [];

    public function __construct(private array $models = [])
    {
        $this->models = array_change_key_case($models, CASE_LOWER);
        $this->parser = (new ParserFactory)->createForNewestSupportedVersion();
        $this->printer = new Standard;
        $this->finder = new NodeFinder;
    }

    public function project(string $root): array
    {
        foreach ($this->phpFiles($root.'/app/Models') as $file) {
            foreach ($this->finder->findInstanceOf($this->parse($file, $this->read($file)), Stmt\Class_::class) as $class) {
                if ($class->name) {
                    $this->models[strtolower($class->namespacedName->toString())] = $this->modelMethods($class);
                }
            }
        }

        $findings = [];
        foreach (['Controllers', 'Resources'] as $directory) {
            foreach ($this->phpFiles($root.'/app/Http/'.$directory) as $file) {
                array_push($findings, ...$this->inspect(substr($file, strlen($root) + 1), $this->read($file)));
            }
        }

        return $findings;
    }

    public function inspect(string $path, string $source): array
    {
        $this->findings = [];
        $resource = str_starts_with($path, 'app/Http/Resources/');
        foreach ($this->finder->findInstanceOf($this->parse($path, $source), Stmt\Class_::class) as $class) {
            if ($class->name === null) {
                continue;
            }

            foreach ($class->getMethods() as $method) {
                $scope = $class->namespacedName->toString().'::'.$method->name;
                $variables = [];
                foreach ($method->params as $parameter) {
                    if ($parameter->var instanceof Expr\Variable && is_string($parameter->var->name)) {
                        $variables[$parameter->var->name] = $this->parameter($parameter->type, $parameter->var);
                    }
                }
                $this->walkList($method->stmts ?? [], $variables, $path, $scope, $resource, ! $resource && $method->isPublic());
            }
        }

        usort($this->findings, fn (array $a, array $b) => [$a['line'], $a['rule']] <=> [$b['line'], $b['rule']]);

        return $this->findings;
    }

    public static function inventory(array $findings): array
    {
        $inventory = [];
        foreach ($findings as $finding) {
            $key = self::key($finding);
            if (! isset($inventory[$key])) {
                $inventory[$key] = [
                    ...array_intersect_key($finding, array_flip(['path', 'rule', 'digest', 'scope', 'source'])),
                    'count' => 0,
                ];
            }
            $inventory[$key]['count']++;
        }
        ksort($inventory);

        return array_values($inventory);
    }

    public static function compare(array $findings, array $baseline): array
    {
        $remaining = [];
        foreach ($baseline as $row) {
            if (! is_array($row) || ! isset($row['path'], $row['rule'], $row['digest'], $row['scope'], $row['source'], $row['count'])
                || ! is_string($row['path']) || ! is_string($row['rule']) || ! is_string($row['digest'])
                || ! is_string($row['scope']) || ! is_string($row['source'])
                || ! preg_match('/\A[0-9a-f]{64}\z/', $row['digest']) || ! is_int($row['count']) || $row['count'] < 1) {
                throw new InvalidArgumentException('Malformed architecture baseline entry.');
            }
            $key = self::key($row);
            if (isset($remaining[$key])) {
                throw new InvalidArgumentException('Duplicate architecture baseline entry for '.$row['path'].'.');
            }
            $remaining[$key] = $row;
        }

        $result = ['reviewed' => [], 'new' => [], 'stale' => []];
        foreach ($findings as $finding) {
            $key = self::key($finding);
            if (($remaining[$key]['count'] ?? 0) > 0) {
                $result['reviewed'][] = $finding;
                $remaining[$key]['count']--;
            } else {
                $result['new'][] = $finding;
            }
        }
        $result['stale'] = array_values(array_filter($remaining, fn (array $entry) => $entry['count'] > 0));

        return $result;
    }

    private static function key(array $row): string
    {
        return $row['path']."\0".$row['rule']."\0".$row['digest'];
    }

    private function parse(string $name, string $source): array
    {
        try {
            return (new NodeTraverser(new NameResolver(null, ['replaceNodes' => false])))
                ->traverse($this->parser->parse($source) ?? []);
        } catch (Throwable $exception) {
            throw new RuntimeException($name.': '.$exception->getMessage(), previous: $exception);
        }
    }

    private function modelMethods(Stmt\Class_ $class): array
    {
        $scopes = [];
        $relations = [];
        $static = [];
        foreach ($class->getMethods() as $method) {
            $name = $method->name->toLowerString();
            if ($method->isStatic()) {
                $static[] = $name;
            } elseif (str_starts_with($name, 'scope')) {
                $scopes[] = substr($name, strlen('scope'));
            }
            if ($method->returnType instanceof Node\Name
                && str_starts_with($this->name($method->returnType), 'illuminate\database\eloquent\relations\\')) {
                $relations[] = $name;
            }
        }

        return ['scopes' => $scopes, 'relations' => $relations, 'static' => $static];
    }

    private function phpFiles(string $directory): array
    {
        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() && ! $file->isLink() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }

    private function read(string $path): string
    {
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException('Unable to read '.$path.'.');
        }

        return $contents;
    }

    private function walkList(array $nodes, array &$variables, string $path, string $scope, bool $resource, bool $httpReturn): void
    {
        foreach ($nodes as $node) {
            $this->walk($node, $variables, $path, $scope, $resource, $httpReturn);
        }
    }

    private function walk(mixed $node, array &$variables, string $path, string $scope, bool $resource, bool $httpReturn): void
    {
        if (is_array($node)) {
            $this->walkList($node, $variables, $path, $scope, $resource, $httpReturn);
        }
        if (! $node instanceof Node) {
            return;
        }
        if ($node instanceof Expr\Closure || $node instanceof Expr\ArrowFunction) {
            $local = $variables;
            foreach ($node->params as $parameter) {
                if ($parameter->var instanceof Expr\Variable && is_string($parameter->var->name)) {
                    $local[$parameter->var->name] = $this->parameter($parameter->type, $parameter->var);
                }
            }
            $this->walk($node instanceof Expr\Closure ? $node->stmts : $node->expr, $local, $path, $scope, $resource, false);

            return;
        }

        if ($node instanceof Stmt\If_) {
            $this->walk($node->cond, $variables, $path, $scope, $resource, $httpReturn);
            $branches = [];
            foreach ([$node->stmts, ...$node->elseifs, $node->else?->stmts ?? []] as $body) {
                $local = $variables;
                $this->walk($body, $local, $path, $scope, $resource, $httpReturn);
                $branches[] = $local;
            }
            $variables = $this->commonTypes($branches);

            return;
        }
        if ($node instanceof Stmt\For_ || $node instanceof Stmt\Foreach_ || $node instanceof Stmt\While_ || $node instanceof Stmt\Do_) {
            $local = $variables;
            $this->walkList(array_map(fn (string $property) => $node->$property, $node->getSubNodeNames()), $local, $path, $scope, $resource, $httpReturn);
            $variables = $this->commonTypes([$variables, $local]);

            return;
        }

        if ($httpReturn && $node instanceof Stmt\Return_) {
            $this->payload($node->expr, $variables, $path, $scope);
        }
        if ($node instanceof Expr) {
            if (! $resource && $this->validation($node, $variables)) {
                $this->report('inline-controller-validation', $node, $path, $scope);
            }
            if ($resource && $this->resourceOperation($node, $variables)) {
                $this->report('resource-business-operation', $node, $path, $scope);
            }
        }

        foreach ($node->getSubNodeNames() as $property) {
            $this->walk($node->$property, $variables, $path, $scope, $resource, $httpReturn);
        }
        if ($node instanceof Stmt\Expression && $node->expr instanceof Expr\MethodCall) {
            $query = $node->expr;
            while ($query instanceof Expr\MethodCall) {
                $query = $query->var;
            }
            if ($query instanceof Expr\Variable && is_string($query->name)) {
                $current = $variables[$query->name] ?? null;
                $result = $this->type($node->expr, $variables);
                if ($current !== null && $result !== null && in_array($current['kind'], self::BUILDERS, true)
                    && $current['kind'] === $result['kind'] && $result['bounded']) {
                    $variables[$query->name] = $result;
                }
            }
        }
        if (($node instanceof Expr\Assign || $node instanceof Expr\AssignRef) && $node->var instanceof Expr\Variable && is_string($node->var->name)) {
            $type = $this->type($node->expr, $variables);
            if ($type === null && $this->isPayload($node->expr)) {
                // An array captures the values at assignment, even when a variable is reassigned later.
                $type = ['kind' => 'payload', 'source' => $node->expr, 'variables' => $variables];
            }
            $variables[$node->var->name] = $type;
        } elseif ($node instanceof Expr\AssignOp && $node->var instanceof Expr\Variable && is_string($node->var->name)) {
            unset($variables[$node->var->name]);
        }
    }

    private function commonTypes(array $branches): array
    {
        $common = array_shift($branches);
        foreach ($branches as $branch) {
            foreach ($common as $name => $type) {
                if ($type !== ($branch[$name] ?? null)) {
                    unset($common[$name]);
                }
            }
        }

        return $common;
    }

    private function payload(?Expr $node, array $variables, string $path, string $scope, bool $projected = false): void
    {
        if ($node instanceof Expr\Array_) {
            foreach ($node->items as $item) {
                $this->payload($item->value, $variables, $path, $scope, $projected);
            }

            return;
        }
        if ($node instanceof Expr\Ternary) {
            $this->payload($node->if ?? $node->cond, $variables, $path, $scope, $projected);
            $this->payload($node->else, $variables, $path, $scope, $projected);

            return;
        }
        if ($node instanceof Expr\BinaryOp\Coalesce) {
            $this->payload($node->left, $variables, $path, $scope, $projected);
            $this->payload($node->right, $variables, $path, $scope, $projected);

            return;
        }
        if ($node instanceof Expr\Match_) {
            foreach ($node->arms as $arm) {
                $this->payload($arm->body, $variables, $path, $scope, $projected);
            }

            return;
        }

        if ($node === null) {
            return;
        }
        if ($this->isResourceCollection($node)) {
            $this->payload($this->argument($node), $variables, $path, $scope, true);

            return;
        }
        if ($this->isResponse($node)) {
            $this->payload($this->argument($node), $variables, $path, $scope, $projected);

            return;
        }
        if ($this->isResponseModifier($node)) {
            $this->payload($node->var, $variables, $path, $scope, $projected);

            return;
        }

        $type = $this->type($node, $variables);
        if ($type === null) {
            return;
        }
        if ($type['kind'] === 'payload') {
            $this->payload($type['source'], $type['variables'], $path, $scope, $projected);

            return;
        }
        if (! $projected && in_array($type['kind'], self::RAW_ELOQUENT, true)) {
            $this->report('raw-eloquent-response', $node, $path, $scope, $type);
        }
        if ($type['kind'] === 'table-query') {
            $this->report('raw-query-builder-response', $node, $path, $scope, $type);
        }
        if (! $type['bounded'] && in_array($type['kind'], self::COLLECTIONS, true)) {
            $this->report('unbounded-api-collection', $node, $path, $scope, $type);
        }
    }

    private function isPayload(Expr $node): bool
    {
        return $node instanceof Expr\Array_ || $node instanceof Expr\Ternary || $node instanceof Expr\BinaryOp\Coalesce
            || $node instanceof Expr\Match_ || $this->isResourceCollection($node) || $this->isResponse($node) || $this->isResponseModifier($node);
    }

    private function isResourceCollection(Expr $node): bool
    {
        return $node instanceof Expr\StaticCall && $this->identifier($node->name) === 'collection'
            && str_ends_with($this->name($node->class), 'resource')
            || $node instanceof Expr\New_ && str_ends_with($this->name($node->class), 'resourcecollection');
    }

    private function isResponse(Expr $node): bool
    {
        return $node instanceof Expr\FuncCall && in_array($this->name($node->name), ['response', 'json_encode'], true)
            || $node instanceof Expr\StaticCall && $this->identifier($node->name) === 'json'
                && in_array($this->name($node->class), ['illuminate\support\facades\response', 'illuminate\http\response'], true)
            || $node instanceof Expr\MethodCall && $this->identifier($node->name) === 'json'
                && $node->var instanceof Expr\FuncCall && $this->name($node->var->name) === 'response'
            || $node instanceof Expr\New_ && in_array($this->name($node->class), ['illuminate\http\jsonresponse', 'illuminate\http\response', 'symfony\component\httpfoundation\jsonresponse'], true);
    }

    private function isResponseModifier(Expr $node): bool
    {
        return $node instanceof Expr\MethodCall
            && in_array($this->identifier($node->name), ['setstatuscode', 'header', 'withheaders', 'withcookie', 'setencodingoptions'], true);
    }

    private function parameter(?Node $type, Expr\Variable $variable): ?array
    {
        $name = $this->name($type instanceof Node\NullableType ? $type->type : $type);
        if ($this->isModel($name)) {
            return $this->typed(self::MODEL, $variable, $name);
        }
        if (str_ends_with($name, 'request') || $name === '' && $variable->name === 'request') {
            return $this->typed('request', $variable);
        }

        return match ($name) {
            'illuminate\database\eloquent\builder' => $this->typed('model-query', $variable),
            'illuminate\database\query\builder' => $this->typed('table-query', $variable),
            default => null,
        };
    }

    private function typed(string $kind, Expr $source, ?string $model = null, bool $bounded = false): array
    {
        return compact('kind', 'model', 'bounded', 'source');
    }

    private function type(?Expr $node, array $variables): ?array
    {
        if ($node instanceof Expr\Variable && is_string($node->name)) {
            return $variables[$node->name] ?? null;
        }
        if ($node instanceof Expr\New_ && $this->isModel($model = $this->name($node->class))) {
            return $this->typed(self::MODEL, $node, $model);
        }
        if ($node instanceof Expr\New_ && $this->name($node->class) === 'illuminate\database\eloquent\collection') {
            return $this->typed('models', $node, bounded: true);
        }
        if ($node instanceof Expr\FuncCall && $this->name($node->name) === 'request' && $this->argument($node) === null) {
            return $this->typed('request', $node);
        }
        if ($node instanceof Expr\FuncCall && $this->name($node->name) === 'collect') {
            $data = $this->type($this->argument($node), $variables);

            return in_array($data['kind'] ?? null, self::COLLECTIONS, true) ? $data : null;
        }
        if ($node instanceof Expr\StaticCall) {
            $class = $this->name($node->class);
            $method = $this->identifier($node->name);
            if ($this->isModel($class)) {
                if (in_array($method, $this->models[$class]['static'] ?? [], true)) {
                    return null;
                }

                return $this->chain($node, $method, $this->typed('model-query', $node, $class));
            }
            if ($class === 'illuminate\support\facades\db') {
                return match ($method) {
                    'table', 'query' => $this->typed('table-query', $node),
                    'select', 'cursor' => $this->typed('rows', $node, bounded: $this->hasSqlLimit($this->argument($node))),
                    default => null,
                };
            }
            if (in_array($class, ['illuminate\support\facades\auth', 'illuminate\support\facades\request'], true) && $method === 'user') {
                return $this->typed(self::MODEL, $node, 'app\models\user');
            }
        }
        if ($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall) {
            $method = $this->identifier($node->name);
            $receiver = $this->type($node->var, $variables);
            if ($receiver !== null && $receiver['kind'] !== 'payload') {
                $type = $this->chain($node, $method, $receiver);
                if ($type !== null) {
                    $type['origins'] = $receiver['origins'] ?? [];
                    if ($node->var instanceof Expr\Variable && ! $receiver['source'] instanceof Expr\Variable) {
                        $type['origins'][] = $receiver['source'];
                    }
                }

                return $type;
            }
        }

        return null;
    }

    private function chain(Expr $source, string $method, array $receiver): ?array
    {
        ['kind' => $kind, 'model' => $model, 'bounded' => $bounded] = $receiver;
        if ($kind === 'request' && $method === 'user') {
            return $this->typed(self::MODEL, $source, 'app\models\user');
        }
        if (in_array($kind, self::BUILDERS, true)) {
            $modelQuery = $kind === 'model-query';
            $methods = $this->models[$model ?? ''] ?? [];
            if (in_array($method, self::QUERY_STEPS, true)
                || str_starts_with($method, 'where') || str_starts_with($method, 'orwhere')
                || in_array($method, $methods['scopes'] ?? [], true)) {
                $query = $method === 'tobase' ? 'table-query' : $kind;

                return $this->typed($query, $source, $model, $bounded || in_array($method, ['limit', 'take', 'forpage'], true) && $this->argument($source) !== null);
            }
            if (in_array($method, ['get', 'all', 'cursor', 'lazy', 'lazybyid', 'lazybyiddesc', 'findmany'], true)
                || $method === 'find' && $this->argument($source) instanceof Expr\Array_) {
                return $this->typed($modelQuery ? 'models' : 'rows', $source, $model, $bounded);
            }
            if (in_array($method, [...self::FIRST, 'find', 'firstornew', 'firstorcreate', 'updateorcreate', 'create', 'make'], true)) {
                return $this->typed($modelQuery ? self::MODEL : 'row', $source, $model, true);
            }
            if (in_array($method, ['paginate', 'simplepaginate', 'cursorpaginate'], true)) {
                return $this->typed($modelQuery ? 'model-page' : 'row-page', $source, $model, true);
            }
            if ($method === 'pluck') {
                return $this->typed('values', $source, bounded: $bounded);
            }
        }
        if ($kind === self::MODEL) {
            if (in_array($method, ['toarray', 'tojson', 'jsonserialize', 'getattributes', 'attributestoarray'], true)
                || $method === 'getraworiginal' && $this->argument($source) === null) {
                return $this->typed('model-array', $source, $model, true);
            }
            if (in_array($method, $this->models[$model ?? '']['relations'] ?? [], true)) {
                return $this->typed('model-query', $source);
            }
            if (in_array($method, ['refresh', 'fresh', 'load', 'loadmissing', 'replicate', 'withoutrelations', 'setrelation', 'append', 'makevisible', 'makehidden'], true)) {
                return $this->typed(self::MODEL, $source, $model, true);
            }
        }
        if (in_array($kind, [...self::COLLECTIONS, 'model-page', 'row-page'], true)) {
            if ($method === 'first' && $kind === 'models') {
                return $this->typed(self::MODEL, $source, $model, true);
            }
            if (in_array($method, self::COLLECTION_STEPS, true)) {
                $preservesModels = ! in_array($method, ['map', 'through', 'flatmap', 'mapwithkeys', 'keys', 'pluck'], true);
                $result = $preservesModels ? $kind : 'values';

                return $this->typed($result, $source, $model, $bounded);
            }
        }

        return null;
    }

    private function validation(Expr $node, array $variables): bool
    {
        if ($node instanceof Expr\FuncCall && $this->name($node->name) === 'validator') {
            return true;
        }
        if ($node instanceof Expr\StaticCall) {
            $class = $this->name($node->class);
            $method = $this->identifier($node->name);

            return $class === 'illuminate\support\facades\validator' && in_array($method, ['make', 'validate'], true)
                || $class === 'illuminate\support\facades\request' && in_array($method, self::VALIDATION, true);
        }
        if ($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall) {
            return in_array($this->identifier($node->name), self::VALIDATION, true)
                && (($this->type($node->var, $variables)['kind'] ?? null) === 'request' || $this->isThis($node->var));
        }

        return false;
    }

    private function resourceOperation(Expr $node, array $variables): bool
    {
        if ($this->validation($node, $variables)) {
            return true;
        }
        if ($node instanceof Expr\StaticCall) {
            $class = $this->name($node->class);
            $method = $this->identifier($node->name);

            return $class === 'illuminate\support\facades\db'
                || $this->isModel($class) && ($this->type($node, $variables) !== null
                    || in_array($method, [...self::MODEL_WRITES, 'count', 'exists', 'doesntexist', 'sum', 'avg', 'min', 'max', 'value'], true))
                || in_array($class, ['illuminate\support\facades\cache', 'illuminate\support\facades\storage'], true)
                    && in_array($method, ['put', 'remember', 'rememberforever', 'add', 'forget', 'delete', 'flush', 'move', 'copy'], true);
        }
        if ($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall) {
            $method = $this->identifier($node->name);
            $target = $this->type($node->var, $variables)['kind'] ?? null;
            if ($this->onResource($node->var) || $target === self::MODEL) {
                return in_array($method, [...self::MODEL_WRITES, 'load', 'loadmissing', 'loadcount', 'refresh', 'fresh', 'query', 'newquery'], true)
                    || in_array($this->type($node, $variables)['kind'] ?? null, self::BUILDERS, true);
            }

            return $node->var instanceof Expr\Variable && in_array($target, self::BUILDERS, true)
                && in_array($method, ['get', 'first', 'find', 'count', 'exists', 'sum', 'avg', 'pluck', 'paginate', ...self::MODEL_WRITES], true);
        }
        if ($node instanceof Expr\Assign || $node instanceof Expr\AssignOp || $node instanceof Expr\AssignRef
            || $node instanceof Expr\PreInc || $node instanceof Expr\PostInc || $node instanceof Expr\PreDec || $node instanceof Expr\PostDec) {
            return ($node->var instanceof Expr\PropertyFetch || $node->var instanceof Expr\ArrayDimFetch)
                && $this->mutatesModel($node->var->var, $variables);
        }

        return false;
    }

    private function mutatesModel(Expr $target, array $variables): bool
    {
        while ($target instanceof Expr\PropertyFetch || $target instanceof Expr\ArrayDimFetch) {
            if ($target instanceof Expr\PropertyFetch && $this->isThis($target->var) && $this->identifier($target->name) === 'resource') {
                return true;
            }
            $target = $target->var;
        }

        return ($this->type($target, $variables)['kind'] ?? null) === self::MODEL;
    }

    private function onResource(Expr $node): bool
    {
        if ($node instanceof Expr\PropertyFetch || $node instanceof Expr\NullsafePropertyFetch || $node instanceof Expr\ArrayDimFetch) {
            return $this->onResource($node->var);
        }

        return $this->isThis($node);
    }

    private function isThis(Expr $node): bool
    {
        return $node instanceof Expr\Variable && $node->name === 'this';
    }

    private function report(string $rule, Expr $node, string $path, string $scope, ?array $type = null): void
    {
        // Include assignments that supplied the value without making line shifts change the fingerprint.
        $nodes = $type === null ? [$node] : [$node, $type['source'], ...($type['origins'] ?? [])];
        $source = implode(' <- ', array_unique(array_map($this->printer->prettyPrintExpr(...), $nodes)));
        $this->findings[] = [
            'path' => $path,
            'line' => $node->getStartLine(),
            'rule' => $rule,
            'scope' => $scope,
            'digest' => hash('sha256', $scope."\0".$source),
            'source' => mb_strimwidth(preg_replace('/\s+/', ' ', $source) ?? $source, 0, 170, '…'),
        ];
    }

    private function isModel(string $name): bool
    {
        return isset($this->models[$name]) || $name === 'illuminate\database\eloquent\model';
    }

    private function hasSqlLimit(?Expr $sql): bool
    {
        return $sql instanceof Node\Scalar\String_ && (bool) preg_match('/\blimit\s+(?:\d+\b|\?)(?:\s+offset\s+\d+)?\s*;?\s*\z/i', $sql->value);
    }

    private function name(?Node $node): string
    {
        return $node instanceof Node\Name ? strtolower($node->getAttribute('resolvedName', $node)->toString()) : '';
    }

    private function identifier(Node $node): string
    {
        return $node instanceof Node\Identifier ? $node->toLowerString() : '';
    }

    private function argument(Expr $call): ?Expr
    {
        $argument = $call->args[0] ?? null;

        return $argument instanceof Node\Arg ? $argument->value : null;
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        $root = dirname(__DIR__, 2);
        require_once $root.'/vendor/autoload.php';

        $format = $argv[1] ?? '';
        if (! in_array($format, ['', '--json'], true) || count($argv) > 2) {
            throw new InvalidArgumentException('Usage: php tools/architecture/backend.php [--json]');
        }

        $baseline = json_decode(file_get_contents(__DIR__.'/backend-baseline.json'), true, flags: JSON_THROW_ON_ERROR);
        if (($baseline['version'] ?? null) !== 1 || ! is_array($baseline['entries'] ?? null)) {
            throw new RuntimeException('Unknown architecture baseline format.');
        }
        $findings = (new BackendArchitecture)->project($root);
        $result = BackendArchitecture::compare($findings, $baseline['entries']);
        $passed = $result['new'] === [] && $result['stale'] === [];
        if ($format === '--json') {
            echo json_encode(['passed' => $passed, ...$result, 'inventory' => BackendArchitecture::inventory($findings)], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
        } else {
            foreach (['new', 'stale'] as $status) {
                foreach ($result[$status] as $entry) {
                    $file = $entry['path'].(isset($entry['line']) ? ':'.$entry['line'] : '');
                    echo $status.' '.$file.' ['.$entry['rule'].'] '.$entry['scope'].': '.$entry['source'].PHP_EOL;
                }
            }
            printf("Backend architecture: %d reviewed, %d new, %d stale fingerprints.\n", count($result['reviewed']), count($result['new']), count($result['stale']));
            if ($passed) {
                echo "BACKEND ARCHITECTURE VERIFIED\n";
            }
        }
        exit($passed ? 0 : 1);
    } catch (Throwable $exception) {
        fwrite(STDERR, 'Backend architecture check failed: '.$exception->getMessage().PHP_EOL);
        exit(2);
    }
}
