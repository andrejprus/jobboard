<?php

namespace Tests\Architecture;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule as LaravelRule;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;
use PHPStan\Type\ObjectType;
use SanderMuller\FluentValidation\FluentRule;

/**
 * Complements the repository AST checks with actual receiver types, including
 * method results, class properties, aliases, forwarded builders and union types.
 *
 * @implements Rule<Expr>
 */
final class EloquentBoundaryRule implements Rule
{
    public const RAW = 'Используйте условия и агрегаты Eloquent вместо ручного запроса.';

    public const JOINS = 'Определите связь Eloquent в модели вместо ручного соединения.';

    public const TABLES = 'Начните запрос с модели и квалифицируйте столбцы средствами модели.';

    public const BUILDER = 'Сохраните типизированный Eloquent Builder.';

    public const VALIDATION = 'Передайте класс модели для проверки существования или уникальности.';

    public const RELATION = 'Опишите связь в модели и укажите её тип.';

    private const OPERATIONS = [
        'select', 'selectone', 'selectresultsets', 'scalar', 'insert', 'update', 'delete', 'statement', 'unprepared',
        'affectingstatement', 'cursor', 'getpdo', 'getreadpdo',
    ];

    private const COLUMNS = [
        'select', 'addselect', 'where', 'orwhere', 'firstwhere', 'wherein', 'orwherein', 'wherenotin', 'wherelike',
        'wherecolumn', 'orwherecolumn', 'wheredate', 'wherenull', 'wherenotnull', 'wherebetween', 'wherejsoncontains',
        'orderby', 'orderbydesc', 'groupby', 'oldest', 'latest', 'pluck', 'value', 'sum', 'min', 'max', 'avg', 'distinct',
    ];

    private const RELATIONS = [
        'belongsto', 'hasone', 'hasmany', 'belongstomany', 'hasonethrough', 'hasmanythrough',
        'morphto', 'morphone', 'morphmany', 'morphtomany', 'morphedbymany',
    ];

    public function getNodeType(): string
    {
        return Expr::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (! $node instanceof Expr\MethodCall && ! $node instanceof Expr\NullsafeMethodCall && ! $node instanceof Expr\StaticCall) {
            return [];
        }
        $methods = $node->name instanceof Identifier ? [$node->name->toLowerString()]
            : array_map(static fn ($value) => strtolower($value->getValue()), $scope->getType($node->name)->getConstantStrings());
        $problem = null;
        $receiver = $node instanceof Expr\StaticCall ? $node->class : $node->var;
        foreach ($methods ?: [''] as $method) {
            if ($method !== '' && ! $this->relevant($method)) {
                continue;
            }
            $classes = $receiver instanceof Name ? [$scope->resolveName($receiver)] : $scope->getType($receiver)->getObjectClassNames();
            foreach ($classes as $class) {
                $problem = $this->problem($class, $method, $node, $scope);
                if ($problem !== null) {
                    break 2;
                }
            }
        }
        if ($problem === null) {
            return [];
        }

        return [RuleErrorBuilder::message($problem[1])->identifier('jobboard.'.$problem[0])->build()];
    }

    private function subtype(string $candidate, string $parent): bool
    {
        return $candidate !== '' && (new ObjectType($parent))->isSuperTypeOf(new ObjectType($candidate))->yes();
    }

    private function relevant(string $method): bool
    {
        return in_array($method, self::COLUMNS, true) || in_array($method, self::OPERATIONS, true)
            || in_array($method, self::RELATIONS, true) || in_array($method, [
                'exists', 'unique', 'from', 'fromsub', 'table', 'query', 'tobase', 'getquery',
                'newbasequerybuilder', 'hascolumn', 'hascolumns', 'hastable', 'hasindex', 'getforeignkeys',
            ], true)
            || str_ends_with($method, 'raw') || str_contains($method, 'join');
    }

    /** @return array{string,string}|null */
    private function problem(string $class, string $method, Expr\MethodCall|Expr\NullsafeMethodCall|Expr\StaticCall $node, Scope $scope): ?array
    {
        $database = $class === DB::class || $this->subtype($class, ConnectionInterface::class) || $this->subtype($class, DatabaseManager::class);
        $model = $this->subtype($class, Model::class);
        $builder = $model || $this->subtype($class, Builder::class) || $this->subtype($class, Relation::class);
        if ($database && (in_array($method, self::OPERATIONS, true) || $method === '')
            || ($builder || $database) && str_ends_with($method, 'raw')) {
            return ['manualQuery', self::RAW];
        }
        if ($builder && str_contains($method, 'join')) {
            return ['manualJoin', self::JOINS];
        }
        if ($database && in_array($method, ['table', 'query'], true)
            || $builder && in_array($method, ['from', 'fromsub'], true)) {
            return ['table', self::TABLES];
        }
        if ($builder && in_array($method, ['tobase', 'getquery', 'newbasequerybuilder'], true)) {
            return ['builder', self::BUILDER];
        }
        $migration = str_contains(str_replace('\\', '/', $scope->getFile()), '/database/migrations/');
        if ($model && in_array($method, self::RELATIONS, true) && ! $migration
            && ! $this->subtype($scope->getClassReflection()?->getName() ?? '', Model::class)) {
            return ['relationship', self::RELATION];
        }
        $first = $node->getRawArgs()[0] ?? null;
        if (! $first instanceof Node\Arg) {
            return null;
        }
        $validation = in_array($class, [LaravelRule::class, FluentRule::class], true) && in_array($method, ['exists', 'unique'], true);
        $schema = $class === Schema::class && ! $migration && in_array($method,
            ['hascolumn', 'hascolumns', 'hastable', 'hasindex', 'getforeignkeys'], true);
        if (! $schema && ! $validation && ! ($builder && in_array($method, self::COLUMNS, true))) {
            return null;
        }
        foreach ($scope->getType($first->value)->getConstantStrings() as $string) {
            $value = $string->getValue();
            if ($validation && ! $this->subtype($value, Model::class)) {
                return ['modelValidation', self::VALIDATION];
            }
            if ($schema || $builder && preg_match('/^[a-z_]\w*\.[a-z_*]\w*(?:->[\w-]+)*$/iD', $value)) {
                return ['table', self::TABLES];
            }
        }

        return null;
    }
}
