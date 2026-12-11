<?php

declare(strict_types=1);

namespace JobBoard\Architecture;

use Illuminate\Container\Container;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Events\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Application;
use Illuminate\View\Compilers\BladeCompiler;
use Illuminate\View\Engines\EngineResolver;
use Illuminate\View\Factory;
use Illuminate\View\FileViewFinder;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitor\ParentConnectingVisitor;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class DatabaseArchitecture extends NodeVisitorAbstract
{
    private const DB = 'illuminate\\support\\facades\\db';

    private const SCHEMA = 'illuminate\\support\\facades\\schema';

    private const FLUENT_RULE = 'sandermuller\\fluentvalidation\\fluentrule';

    private const RAW = [
        'raw', 'selectraw', 'whereraw', 'orwhereraw', 'havingraw', 'orhavingraw', 'orderbyraw',
        'groupbyraw', 'fromraw', 'ororderbyraw', 'whererowvaluesraw',
    ];

    private const EXECUTION = [
        'select', 'selectone', 'selectresultsets', 'scalar', 'insert', 'update', 'delete',
        'statement', 'unprepared', 'affectingstatement', 'cursor',
    ];

    private const JOINS = [
        'join', 'leftjoin', 'rightjoin', 'crossjoin', 'joinsub', 'leftjoinsub', 'rightjoinsub',
        'joinlateral', 'leftjoinlateral', 'joinwhere', 'leftjoinwhere', 'rightjoinwhere', 'crossjoinsub',
    ];

    private const COLUMNS = [
        'select', 'addselect', 'where', 'orwhere', 'wherecolumn', 'orwherecolumn', 'wherein', 'orwherein',
        'wherenotin', 'wherebetween', 'wherenull', 'orwherenull', 'wherenotnull', 'orwherenotnull',
        'wherelike', 'orwherelike', 'wherenotlike', 'orwherenotlike', 'wheredate', 'wherejsoncontains', 'wherejsoncontainskey', 'orderby',
        'orderbydesc', 'groupby', 'having', 'latest', 'oldest', 'value', 'pluck', 'get', 'distinct',
    ];

    private const BUILDER_CHAIN = ['select', 'addselect', 'with', 'withcount', 'withexists', 'when', 'latest', 'oldest', 'reorder', 'limit'];

    private array $findings = [];

    private array $context = [];

    private array $types = [];

    private array $values = [];

    private string $path = '';

    private ?string $template = null;

    private string $compiled = '';

    /** @param array<string, true> $tables */
    public function __construct(private array $tables = []) {}

    public function inspect(string $path, string $source): array
    {
        $this->path = $path;
        $this->findings = $this->context = $this->types = $this->values = [];
        $this->template = str_ends_with($path, '.blade.php') ? $source : null;
        $this->compiled = $this->template === null ? $source : self::compileBlade($source);
        $nodes = (new NodeTraverser(new NameResolver, new ParentConnectingVisitor(weakReferences: true)))->traverse(self::parse($this->compiled));
        (new NodeTraverser($this))->traverse($nodes);

        return $this->template === null ? $this->findings : array_values(array_unique($this->findings, SORT_REGULAR));
    }

    /** @return iterable<array{file: string, line: int, class: string, method: string, rule: string, fix: string}> */
    public static function project(string $root): iterable
    {
        $tables = [];
        $finder = new NodeFinder;
        foreach (self::files($root, ['database/migrations']) as $path) {
            $nodes = (new NodeTraverser(new NameResolver))->traverse(self::parse(file_get_contents($root.'/'.$path)));
            foreach ($finder->findInstanceOf($nodes, Expr\StaticCall::class) as $call) {
                $first = $call->getRawArgs()[0] ?? null;
                if (self::name($call->class) === self::SCHEMA && self::name($call->name) === 'create'
                    && $first instanceof Node\Arg && $first->value instanceof String_) {
                    $tables[$first->value->value] = true;
                }
            }
        }

        $rule = new self($tables);
        foreach (self::files($root, ['app', 'artisan', 'bootstrap', 'config', 'database', 'lang', 'public/index.php',
            'rector.php', 'routes', 'resources', 'tests', 'tools']) as $path) {
            yield from $rule->inspect($path, file_get_contents($root.'/'.$path));
        }
    }

    public function enterNode(Node $node): null
    {
        if ($node instanceof Stmt\ClassLike) {
            $this->context[] = ['class', $node->namespacedName?->toString() ?? $node->name?->toString() ?? '(anonymous)'];
        }
        if ($node instanceof Stmt\Function_ || $node instanceof Stmt\ClassMethod) {
            $this->context[] = ['method', $node->name->toString()];
            $this->types = $this->values = [];
        }
        if ($node instanceof Name) {
            $type = self::name($node);
            if ($type === 'illuminate\\database\\query\\builder') {
                $this->add($node, 'builder', 'Используйте Illuminate\\Database\\Eloquent\\Builder.');
            }
            if (in_array($type, ['illuminate\\database\\query\\expression', 'illuminate\\contracts\\database\\query\\expression'], true)) {
                $this->add($node, 'raw', 'Используйте штатные агрегаты и условия Eloquent.');
            }
        }
        if ($node instanceof Node\Param && $node->var instanceof Expr\Variable && is_string($node->var->name)) {
            $this->types[$node->var->name] = self::name($node->type);
            unset($this->values[$node->var->name]);
        }
        if ($node instanceof Expr\Assign && $node->var instanceof Expr\Variable && is_string($node->var->name)) {
            $this->types[$node->var->name] = $this->type($node->expr);
            $this->values[$node->var->name] = $this->literal($node->expr);
        }
        if ($node instanceof String_ && (str_starts_with($this->path, 'app/Http/Requests/') || str_starts_with($this->path, 'app/Rules/'))
            && preg_match('/(?:^|\|)(?:exists|unique):([a-z_][a-z0-9_]*)(?:[|,]|$)/i', $node->value, $rule)
            && isset($this->tables[$rule[1]])) {
            $this->add($node, 'validation', 'Замените строковое правило ссылкой на класс модели.');
        }
        if ($node instanceof Expr\New_ && self::nativeDatabase(self::name($node->class))) {
            $this->add($node, 'raw', 'Используйте модели Eloquent или Schema Builder.');
        }
        if ($node instanceof Expr\FuncCall && in_array(self::name($node->name), ['mysqli_query', 'mysqli_prepare', 'pg_query', 'pg_query_params', 'pg_prepare', 'sqlite_query'], true)) {
            $this->add($node, 'raw', 'Выполняйте операции через модель Eloquent.');
        }
        if ($node instanceof Expr\StaticCall || $node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall) {
            $this->inspectCall($node);
        }

        return null;
    }

    public function leaveNode(Node $node): null
    {
        if ($node instanceof Stmt\ClassLike || $node instanceof Stmt\ClassMethod || $node instanceof Stmt\Function_) {
            array_pop($this->context);
        }

        return null;
    }

    private function inspectCall(Expr\StaticCall|Expr\MethodCall|Expr\NullsafeMethodCall $node): void
    {
        $method = $node->name instanceof Expr ? strtolower($this->literal($node->name) ?? '') : self::name($node->name);
        $class = $node instanceof Expr\StaticCall ? $this->staticReceiver($node) : '';
        $arguments = $node->getRawArgs();
        $first = ($arguments[0] ?? null) instanceof Node\Arg ? $arguments[0]->value : null;
        $literal = $first === null ? null : $this->literal($first);
        $tableLiteral = $literal !== null && $this->tableName($literal);
        $receiver = $node instanceof Expr\StaticCall ? $class : $this->type($node->var);
        $connection = in_array($receiver, [self::DB, 'db'], true) || str_starts_with($receiver, 'illuminate\\database\\') && str_contains($receiver, 'connection');
        $pdo = self::nativeDatabase($receiver);
        $queryBuilder = in_array($receiver, ['illuminate\\database\\eloquent\\builder', 'illuminate\\database\\query\\builder'], true);
        $factoryValues = $method === 'raw' && str_starts_with($receiver, 'database\\factories\\');

        if (in_array($method, self::RAW, true) && ! $factoryValues || in_array($method, ['statement', 'unprepared', 'affectingstatement', 'selectone', 'selectresultsets'], true)
            || $connection && in_array($method, self::EXECUTION, true)
            || $pdo && in_array($method, ['query', 'querysingle', 'prepare', 'exec'], true)
            || $connection && $method === ''
            || in_array($method, ['getpdo', 'getreadpdo'], true)) {
            $this->add($node, 'raw', 'Замените SQL на условия, связи и агрегаты Eloquent.');
        }
        if ($connection && in_array($method, ['table', 'query'], true)
            || in_array($method, ['from', 'fromsub'], true) && ($queryBuilder || $first instanceof String_ || $tableLiteral || $method === 'fromsub')
            || $method === 'settable' && $literal !== null
                && ! str_starts_with($this->path, 'app/Models/') && ! str_starts_with($this->path, 'database/migrations/')) {
            $this->add($node, 'table', 'Начните запрос с Model::query() или отношения модели.');
        }
        if (in_array($method, ['tobase', 'getquery'], true) && $arguments === []
            || $method === 'getconnection' && ($connection || str_starts_with($receiver, 'app\\models\\')) && ! $this->isTransactionConnection($node)) {
            $this->add($node, 'builder', 'Сохраните типизированный Eloquent Builder.');
        }
        if (in_array($method, self::JOINS, true) && ($method !== 'join' || $queryBuilder || $connection || count($arguments) > 2
            || $tableLiteral)) {
            $this->add($node, 'join', 'Опишите связь в модели и используйте whereHas, with или withCount.');
        }
        if (in_array($receiver, ['illuminate\\validation\\rule', self::FLUENT_RULE], true)
            && in_array($method, ['exists', 'unique'], true) && ($first instanceof String_ || $tableLiteral)) {
            $this->add($node, 'validation', 'Передайте класс модели в правило Laravel.');
        }
        if (in_array($method, ['assertdatabasehas', 'assertdatabasemissing', 'assertdatabasecount', 'assertdatabaseempty', 'assertsoftdeleted'], true)
            && $tableLiteral) {
            $this->add($node, 'table', 'Передайте модели в проверки базы данных.');
        }
        if (! str_starts_with($this->path, 'database/migrations/') && in_array($method, self::COLUMNS, true)
            && $first !== null && ($this->qualifiedColumn($first, $queryBuilder, $method)
                || in_array($method, ['wherecolumn', 'orwherecolumn', 'pluck'], true)
                    && isset($arguments[1]) && $arguments[1] instanceof Node\Arg && $this->qualifiedColumn($arguments[1]->value, $queryBuilder))) {
            $this->add($node, 'table', 'Квалифицируйте столбец через модель или используйте отношение.');
        }
    }

    private function isTransactionConnection(Expr $node): bool
    {
        $parent = $node->getAttribute('weak_parent')?->get();

        return $parent instanceof Expr\MethodCall && $parent->var === $node
            && in_array(self::name($parent->name), ['transaction', 'aftercommit'], true);
    }

    private static function nativeDatabase(string $class): bool
    {
        return in_array($class, ['pdo', 'sqlite3'], true) || str_starts_with($class, 'pdo\\');
    }

    private function staticReceiver(Expr\StaticCall $call): string
    {
        return $call->class instanceof Expr
            ? strtolower(ltrim($this->literal($call->class) ?? '', '\\'))
            : self::name($call->class);
    }

    private function type(Expr $source): string
    {
        if ($source instanceof Expr\Variable && is_string($source->name)) {
            return $this->types[$source->name] ?? '';
        }
        if ($source instanceof Expr\New_) {
            return self::name($source->class);
        }
        if ($source instanceof Expr\StaticCall && in_array($this->staticReceiver($source), [self::DB, 'db'], true)
            && in_array(self::name($source->name), ['connection', 'getconnection'], true)) {
            return 'illuminate\\database\\connection';
        }
        if ($source instanceof Expr\StaticCall && str_starts_with($this->staticReceiver($source), 'app\\models\\')
            && self::name($source->name) === 'query') {
            return 'illuminate\\database\\eloquent\\builder';
        }
        if ($source instanceof Expr\StaticCall && $this->staticReceiver($source) === self::FLUENT_RULE) {
            return self::FLUENT_RULE;
        }
        if ($source instanceof Expr\FuncCall && in_array(self::name($source->name), ['app', 'resolve'], true)
            && ($source->getRawArgs()[0]->value ?? null) instanceof String_ && $source->getRawArgs()[0]->value->value === 'db') {
            return self::DB;
        }
        if ($source instanceof Expr\MethodCall || $source instanceof Expr\NullsafeMethodCall) {
            $method = $source->name instanceof Expr ? strtolower($this->literal($source->name) ?? '') : self::name($source->name);
            $receiver = $this->type($source->var);
            if ($method === 'make' && ($source->getRawArgs()[0]->value ?? null) instanceof String_
                && $source->getRawArgs()[0]->value->value === 'db') {
                return self::DB;
            }
            if (str_ends_with($receiver, '\\builder') && (str_starts_with($method, 'where') || str_starts_with($method, 'order')
                || in_array($method, self::BUILDER_CHAIN, true))) {
                return $receiver;
            }

            return match ($method) {
                'getpdo', 'getreadpdo' => 'pdo',
                'getconnection', 'connection' => $receiver === self::DB || $receiver === 'db'
                    || str_starts_with($receiver, 'app\\models\\') || str_ends_with($receiver, '\\builder')
                    ? 'illuminate\\database\\connection' : '',
                'tobase', 'getquery' => 'illuminate\\database\\query\\builder',
                'newquery', 'newmodelquery' => str_starts_with($receiver, 'app\\models\\') ? 'illuminate\\database\\eloquent\\builder' : '',
                default => $receiver === self::FLUENT_RULE || str_starts_with($receiver, 'database\\factories\\') ? $receiver : '',
            };
        }

        return '';
    }

    private function literal(Expr $source): ?string
    {
        if ($source instanceof String_) {
            return $source->value;
        }
        if ($source instanceof Expr\ClassConstFetch && $source->class instanceof Name && self::name($source->name) === 'class') {
            return $source->class->toString();
        }
        if ($source instanceof Expr\Variable && is_string($source->name)) {
            return $this->values[$source->name] ?? null;
        }
        if ($source instanceof Expr\BinaryOp\Concat) {
            $left = $this->literal($source->left);
            $right = $this->literal($source->right);

            return $left !== null && $right !== null ? $left.$right : null;
        }

        return null;
    }

    private function qualifiedColumn(Expr $expression, bool $queryBuilder, ?string $method = null): bool
    {
        $literal = $this->literal($expression);
        if ($literal !== null) {
            return str_contains($literal, '.') && (isset($this->tables[explode('.', $literal, 2)[0]])
                || $queryBuilder && preg_match('/\A[a-z_][a-z0-9_]*\.[a-z_][a-z0-9_]*(?:->[-\w]+)*\z/i', $literal) === 1);
        }
        if ($expression instanceof Expr\Array_) {
            foreach ($expression->items as $item) {
                if (in_array($method, ['where', 'orwhere'], true)) {
                    $column = $item->key ?? ($item->value instanceof Expr\Array_ ? ($item->value->items[0]->value ?? null) : null);
                    if ($column instanceof Expr && $this->qualifiedColumn($column, $queryBuilder)) {
                        return true;
                    }

                    continue;
                }
                if ($this->qualifiedColumn($item->value, $queryBuilder)
                    || $item->key !== null && $this->qualifiedColumn($item->key, $queryBuilder)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function tableName(string $value): bool
    {
        return isset($this->tables[explode(' ', $value, 2)[0]]);
    }

    private function add(Node $node, string $rule, string $fix): void
    {
        $scope = array_column($this->context, 1, 0);
        $this->findings[] = [
            'file' => $this->path, 'line' => $this->originalLine($node),
            'class' => $scope['class'] ?? '—', 'method' => $scope['method'] ?? '—',
            'rule' => $rule, 'fix' => $fix,
        ];
    }

    private function originalLine(Node $node): int
    {
        if ($this->template === null) {
            return $node->getStartLine();
        }

        $start = $node->getStartFilePos();
        $expression = substr($this->compiled, $start, $node->getEndFilePos() - $start + 1);
        if ($expression === '') {
            return $node->getStartLine();
        }

        $index = substr_count(substr($this->compiled, 0, $start), $expression);
        $position = strpos($this->template, $expression);
        if ($position === false) {
            return $node->getStartLine();
        }
        for ($occurrence = 0; $occurrence < $index; $occurrence++) {
            $next = strpos($this->template, $expression, $position + strlen($expression));
            if ($next === false) {
                break;
            }
            $position = $next;
        }

        return substr_count(substr($this->template, 0, $position), "\n") + 1;
    }

    private static function compileBlade(string $source): string
    {
        $container = Container::getInstance();
        $root = dirname(__DIR__, 2);
        $app = new Application($root);
        try {
            $files = new Filesystem;
            $views = new Factory(new EngineResolver, new FileViewFinder($files, [$root.'/resources/views']), new Dispatcher($app));
            $views->addNamespace('mail', $root.'/vendor/laravel/framework/src/Illuminate/Mail/resources/views/html');
            $app->instance(ViewFactory::class, $views);

            return (new BladeCompiler($files, sys_get_temp_dir(), shouldCache: false))->compileString($source);
        } finally {
            Container::setInstance($container);
        }
    }

    private static function name(Node|string|null $node): string
    {
        return $node instanceof Name || $node instanceof Identifier ? strtolower($node->toString()) : '';
    }

    private static function parse(string $source): array
    {
        return (new ParserFactory)->createForNewestSupportedVersion()->parse($source) ?? [];
    }

    private static function files(string $root, array $directories): iterable
    {
        foreach ($directories as $directory) {
            $path = $root.'/'.$directory;
            if (is_file($path)) {
                yield $directory;

                continue;
            }
            if (! is_dir($path)) {
                continue;
            }

            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path)) as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    yield substr($file->getPathname(), strlen($root) + 1);
                }
            }
        }
    }
}
