<?php

declare(strict_types=1);

use App\Enums\HasValues;
use App\Models\Settings\UserSetting;
use App\Rules\SafeUrl;
use App\Services\Identity\Passwords;
use App\Services\Settings\CandidatePrivacy;
use App\Support\Settings\SettingsSchema;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\RuleSet;

/** Read the portable subset of a FormRequest without invoking it or running a validation callback. */
final class ClientRuleReader
{
    private array $methods = [];

    private array $stack = [];

    private array $defaults = [];

    private array $httpMethods = [];

    private array $routeParameters = [];

    private ?string $routeName = null;

    public function fields(string $class, array $defaults, array $methods = [], array $parameters = [], ?string $routeName = null): array
    {
        $this->defaults = $defaults;
        $this->httpMethods = $methods;
        $this->routeParameters = $parameters;
        $this->routeName = $routeName;
        $schema = $this->method($class, 'rules', [], $class);
        $fields = [];
        foreach (is_array($schema) ? $schema : [] as $key => $rule) {
            if (is_string($key)) {
                $fields += ClientField::fromValue($rule)->entries($key);
            }
        }
        ksort($fields);

        return $fields;
    }

    private function method(string $class, string $method, array $args, string $receiver): mixed
    {
        if (! str_starts_with($class, 'App\\') || ! method_exists($class, $method)) {
            return UnresolvedRule::Value;
        }
        $reflection = new ReflectionMethod($class, $method);
        $file = $reflection->getFileName();
        if (! $file || ! str_starts_with($file, app_path().DIRECTORY_SEPARATOR)) {
            return UnresolvedRule::Value;
        }
        if (! isset($this->methods[$file])) {
            $ast = (new NodeTraverser(new NameResolver))->traverse((new ParserFactory)->createForNewestSupportedVersion()->parse(file_get_contents($file)) ?? []);
            $this->methods[$file] = [];
            foreach ((new NodeFinder)->findInstanceOf($ast, Stmt\ClassMethod::class) as $node) {
                $this->methods[$file][$node->getStartLine()] = $node;
            }
        }
        $node = $this->methods[$file][$reflection->getStartLine()] ?? null;
        $id = $file.':'.$reflection->getStartLine();
        if (! $node || isset($this->stack[$id])) {
            return UnresolvedRule::Value;
        }
        $this->stack[$id] = true;
        try {
            $env = ['self' => $reflection->getDeclaringClass()->getName(), 'this' => $receiver];
            foreach ($node->params as $index => $parameter) {
                $env[$parameter->var->name] = $args[$index] ?? ($parameter->default ? $this->value($parameter->default, $env) : UnresolvedRule::Value);
            }
            $returns = [];
            $this->statements($node->stmts ?? [], $env, $returns);

            return $this->intersection($returns);
        } finally {
            unset($this->stack[$id]);
        }
    }

    private function intersection(array $values): mixed
    {
        if (! $values) {
            return UnresolvedRule::Value;
        }
        $first = array_shift($values);
        foreach ($values as $other) {
            if ($first === $other) {
                continue;
            }
            if ($first instanceof ClientField && $other instanceof ClientField) {
                $rules = $this->commonMap($first->rules, $other->rules);
                foreach (['sometimes', '_excluded'] as $optional) {
                    if (isset($first->rules[$optional]) || isset($other->rules[$optional])) {
                        $rules[$optional] = true;
                    }
                }
                $first = new ClientField($rules);
            } elseif (is_array($first) && is_array($other) && ! array_is_list($first) && ! array_is_list($other)) {
                $first = $this->commonMap($first, $other);
            } else {
                return UnresolvedRule::Value;
            }
        }

        return $first;
    }

    private function commonMap(array $left, array $right): array
    {
        $result = [];
        foreach (array_intersect_key($left, $right) as $name => $l) {
            $value = $this->intersection([$l, $right[$name]]);
            if ($value !== UnresolvedRule::Value) {
                $result[$name] = $value;
            }
        }

        return $result;
    }

    private function statements(array $statements, array &$env, array &$returns): bool
    {
        foreach ($statements as $stmt) {
            if ($stmt instanceof Stmt\Return_) {
                $returns[] = $this->value($stmt->expr, $env);

                return true;
            }
            if ($stmt instanceof Stmt\Expression && ($stmt->expr instanceof Expr\Assign || $stmt->expr instanceof Expr\AssignOp\Plus)) {
                $assign = $stmt->expr;
                $value = $this->value($assign->expr, $env);
                if ($assign->var instanceof Expr\Variable && is_string($name = $assign->var->name)) {
                    if ($assign instanceof Expr\AssignOp\Plus) {
                        if (is_array($env[$name] ?? null) && is_array($value)) {
                            $env[$name] += $value;
                        }
                    } else {
                        $env[$name] = $value;
                    }
                } elseif ($assign->var instanceof Expr\ArrayDimFetch && $assign->var->var instanceof Expr\Variable) {
                    $name = $assign->var->var->name;
                    $key = $this->value($assign->var->dim, $env);
                    if (is_array($env[$name] ?? null) && (is_string($key) || is_int($key))) {
                        $env[$name][$key] = $value;
                    }
                }
            } elseif ($stmt instanceof Stmt\Expression && $stmt->expr instanceof Expr\MethodCall) {
                $base = $stmt->expr->var;
                while ($base instanceof Expr\MethodCall) {
                    $base = $base->var;
                }
                if ($base instanceof Expr\Variable && is_string($base->name) && ($env[$base->name] ?? null) instanceof ClientField) {
                    $env[$base->name] = $this->value($stmt->expr, $env);
                }
            } elseif ($stmt instanceof Stmt\If_) {
                $condition = $this->value($stmt->cond, $env);
                $alternates = $stmt->elseifs ? [new Stmt\If_($stmt->elseifs[0]->cond, [
                    'stmts' => $stmt->elseifs[0]->stmts, 'elseifs' => array_slice($stmt->elseifs, 1), 'else' => $stmt->else,
                ])] : ($stmt->else?->stmts ?? []);
                if (is_scalar($condition) || $condition === null) {
                    if ($this->statements($condition ? $stmt->stmts : $alternates, $env, $returns)) {
                        return true;
                    }
                } else {
                    $left = $right = $env;
                    $doneLeft = $this->statements($stmt->stmts, $left, $returns);
                    $doneRight = $this->statements($alternates, $right, $returns);
                    if ($doneLeft && $doneRight) {
                        return true;
                    }
                    $env = $doneLeft ? $right : ($doneRight ? $left : $this->commonMap($left, $right));
                }
            } elseif ($stmt instanceof Stmt\Foreach_ && $stmt->valueVar instanceof Expr\Variable) {
                $values = $this->value($stmt->expr, $env);
                if (is_array($values) && count($values) < 500) {
                    foreach ($values as $key => $value) {
                        $env[$stmt->valueVar->name] = $value;
                        if ($stmt->keyVar instanceof Expr\Variable) {
                            $env[$stmt->keyVar->name] = $key;
                        }
                        $this->statements($stmt->stmts, $env, $returns);
                    }
                }
            }
        }

        return false;
    }

    private function value(?Node $node, array $env): mixed
    {
        $unknown = UnresolvedRule::Value;
        if ($node instanceof Node\Scalar\String_ || $node instanceof Node\Scalar\Int_ || $node instanceof Node\Scalar\Float_) {
            return $node->value;
        }
        if ($node instanceof Expr\Variable && is_string($node->name)) {
            return array_key_exists($node->name, $env) ? $env[$node->name] : $unknown;
        }
        if ($node instanceof Expr\ConstFetch) {
            return match ($node->name->toLowerString()) {
                'true' => true, 'false' => false, 'null' => null, default => $unknown
            };
        }
        if ($node instanceof Expr\ClassConstFetch && $node->name instanceof Node\Identifier && $node->class instanceof Node\Name) {
            $class = $this->className($node->class, $env);
            $constant = $node->name->toString();
            if ($constant === 'class') {
                return $class;
            }
            if (str_starts_with($class, 'App\\') && class_exists($class)) {
                $definition = (new ReflectionClass($class))->getReflectionConstant($constant);
                if ($definition !== false) {
                    return $definition->getValue();
                }
            }
        }
        if ($node instanceof Expr\PropertyFetch && $node->name instanceof Node\Identifier && $node->name->toString() === 'value') {
            $from = $this->value($node->var, $env);

            return $from instanceof BackedEnum ? $from->value : $unknown;
        }
        if ($node instanceof Expr\Array_) {
            $result = [];
            foreach ($node->items as $item) {
                if (! $item) {
                    continue;
                }
                $value = $this->value($item->value, $env);
                if ($item->unpack) {
                    if (is_array($value)) {
                        $result = [...$result, ...$value];
                    } else {
                        // A partial list must never become an exclusive client-side allowlist.
                        $result[] = $unknown;
                    }
                } elseif ($item->key) {
                    $key = $this->value($item->key, $env);
                    if (is_string($key) || is_int($key)) {
                        $result[$key] = $value;
                    }
                } else {
                    $result[] = $value;
                }
            }

            return $result;
        }
        if ($node instanceof Expr\ArrayDimFetch) {
            $array = $this->value($node->var, $env);
            $key = $this->value($node->dim, $env);

            return is_array($array) && (is_string($key) || is_int($key)) ? ($array[$key] ?? $unknown) : $unknown;
        }
        if ($node instanceof Expr\Match_) {
            $subject = $this->value($node->cond, $env);
            $possible = [];
            foreach ($node->arms as $arm) {
                if ($subject === $unknown) {
                    $possible[] = $this->value($arm->body, $env);
                } elseif ($arm->conds === null || array_any($arm->conds, fn ($expr) => $this->value($expr, $env) === $subject)) {
                    return $this->value($arm->body, $env);
                }
            }

            return $this->intersection($possible);
        }
        if ($node instanceof Expr\Ternary) {
            $when = $this->value($node->cond, $env);
            if (is_scalar($when) || $when === null) {
                return $this->value($when ? ($node->if ?? $node->cond) : $node->else, $env);
            }

            return $this->intersection([$this->value($node->if ?? $node->cond, $env), $this->value($node->else, $env)]);
        }
        if ($node instanceof Expr\BooleanNot) {
            $inner = $this->value($node->expr, $env);

            return is_bool($inner) ? ! $inner : $unknown;
        }
        if ($node instanceof Expr\UnaryMinus || $node instanceof Expr\UnaryPlus) {
            $number = $this->value($node->expr, $env);

            return is_int($number) || is_float($number) ? ($node instanceof Expr\UnaryMinus ? -$number : $number) : $unknown;
        }
        if ($node instanceof Expr\BinaryOp) {
            $left = $this->value($node->left, $env);
            $right = $this->value($node->right, $env);
            if ($left === $unknown || $right === $unknown) {
                return $unknown;
            }
            if ($node instanceof Expr\BinaryOp\Identical) {
                return $left === $right;
            }
            if ($node instanceof Expr\BinaryOp\NotIdentical) {
                return $left !== $right;
            }
            if ($node instanceof Expr\BinaryOp\Concat && is_scalar($left) && is_scalar($right)) {
                return $left.$right;
            }
            if ($node instanceof Expr\BinaryOp\Plus && is_array($left) && is_array($right)) {
                return $left + $right;
            }
        }
        if ($node instanceof Expr\ArrowFunction) {
            return $node;
        }
        if ($node instanceof Expr\FuncCall && $node->name instanceof Expr\Variable) {
            $arrow = $this->value($node->name, $env);
            if ($arrow instanceof Expr\ArrowFunction) {
                $args = array_map(fn ($arg) => $arg instanceof Node\Arg ? $this->value($arg->value, $env) : $unknown, $node->args);

                return $this->callArrow($arrow, $args, $env);
            }
        }
        if ($node instanceof Expr\FuncCall && $node->name instanceof Node\Name) {
            $args = array_map(fn ($arg) => $arg instanceof Node\Arg ? $this->value($arg->value, $env) : $unknown, $node->args);
            $first = $args[0] ?? null;

            return match ($node->name->toString()) {
                'array_column' => is_array($first) && is_string($args[1] ?? null) ? array_column($first, $args[1]) : $unknown,
                'array_keys' => is_array($first) ? array_keys($first) : $unknown,
                'array_fill_keys' => is_array($first) && array_all($first, static fn ($value) => is_string($value)) ? array_fill_keys($first, $args[1] ?? $unknown) : $unknown,
                'implode' => is_string($first) && is_array($args[1] ?? null) && array_all($args[1], static fn ($value) => is_scalar($value)) ? implode($first, $args[1]) : $unknown,
                default => $unknown,
            };
        }
        if ($node instanceof Expr\New_ && $node->class instanceof Node\Name && $node->class->toString() === SettingsSchema::class) {
            $fields = $this->value($node->args[0]->value, $env);

            return is_array($fields) ? new SettingsSchema($fields) : $unknown;
        }
        if ($node instanceof Expr\New_ && $node->class instanceof Node\Name && $node->class->toString() === SafeUrl::class) {
            return (new ClientField)->with('url');
        }
        if (! (($node instanceof Expr\MethodCall || $node instanceof Expr\StaticCall) && $node->name instanceof Node\Identifier)) {
            return $unknown;
        }
        $method = $node->name->toString();
        $args = array_map(fn ($arg) => $arg instanceof Node\Arg ? $this->value($arg->value, $env) : $unknown, $node->args);
        if ($node instanceof Expr\StaticCall && $node->class instanceof Node\Name) {
            $class = $this->className($node->class, $env);
            if (in_array($class, [FluentRule::class, Rule::class], true)) {
                return (new ClientField)->with($method, $args);
            }
            if ($class === Arr::class && $method === 'only' && is_array($args[0] ?? null) && is_array($args[1] ?? null)) {
                return Arr::only($args[0], $args[1]);
            }
            if ($class === RuleSet::class && $method === 'from') {
                return $args[0] ?? $unknown;
            }
            if (is_subclass_of($class, BackedEnum::class)) {
                if ($method === 'cases') {
                    return $class::cases();
                }
                if ($method === 'values' && ! $args && in_array(HasValues::class, class_uses($class), true)) {
                    return array_column($class::cases(), 'value');
                }
            }
            if ($this->ruleSource($class)) {
                return $this->method($class, $method, $args, $env['this']);
            }
        }
        if ($node instanceof Expr\MethodCall) {
            if ($node->var instanceof Expr\Variable && $node->var->name === 'this') {
                if ($method === 'routeIs' && $this->routeName !== null && array_all($args, static fn ($value) => is_string($value))) {
                    return Str::is($args, $this->routeName);
                }
                if ($method === 'route' && is_string($args[0] ?? null)) {
                    return $this->defaults[$args[0]] ?? (in_array($args[0], $this->routeParameters, true) ? $unknown : null);
                }
                if ($method === 'isMethod' && is_string($args[0] ?? null) && $this->httpMethods) {
                    if (! in_array(strtoupper($args[0]), $this->httpMethods, true)) {
                        return false;
                    }

                    return count($this->httpMethods) === 1 ? true : $unknown;
                }
                if ($this->ruleSource($env['this'])) {
                    return $this->method($env['this'], $method, $args, $env['this']);
                }
            }
            $base = $this->value($node->var, $env);
            if ($base instanceof SettingsSchema && $method === 'rules') {
                return $base->rules();
            }
            if ($base instanceof ClientField) {
                if (in_array($method, ['when', 'unless'], true)) {
                    $condition = $args[0] ?? $unknown;
                    $then = $args[1] ?? $unknown;
                    $otherwise = $args[2] ?? null;
                    $branch = fn ($callback) => $callback instanceof Expr\ArrowFunction ? $this->callArrow($callback, [$base, $condition], $env) : ($callback === null ? $base : $unknown);
                    if (is_bool($condition)) {
                        return $branch(($condition === ($method === 'when')) ? $then : $otherwise);
                    }

                    return $this->intersection([$branch($then), $branch($otherwise)]);
                }

                return $base->with($method, $args);
            }
        }

        return $unknown;
    }

    private function callArrow(Expr\ArrowFunction $arrow, array $args, array $env): mixed
    {
        foreach ($arrow->params as $index => $parameter) {
            $env[$parameter->var->name] = $args[$index] ?? UnresolvedRule::Value;
        }

        return $this->value($arrow->expr, $env);
    }

    private function ruleSource(string $class): bool
    {
        return str_starts_with($class, 'App\\Rules\\') || str_starts_with($class, 'App\\Http\\Requests\\') || in_array($class, [Passwords::class, CandidatePrivacy::class, UserSetting::class], true);
    }

    private function className(Node\Name $class, array $env): string
    {
        return match ($class->toString()) {
            'self' => $env['self'], 'static' => $env['this'], 'parent' => get_parent_class($env['self']) ?: '',
            default => $class->toString(),
        };
    }
}
