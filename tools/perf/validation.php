<?php

declare(strict_types=1);

namespace JobBoard\Benchmarks;

use App\Rules\BatchedIds;
use Closure;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\RuleSet;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// This connection is created specifically for the benchmark and never reads the configured database.
config(['database.default' => 'validation_benchmark', 'database.connections.validation_benchmark' => [
    'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true,
]]);
final class BenchmarkReference extends Model
{
    public $timestamps = false;
}

Schema::create((new BenchmarkReference)->getTable(), function (Blueprint $table): void {
    $table->id();
    $table->unsignedBigInteger('country_id');
    $table->boolean('active');
});
for ($offset = 0; $offset < 10000; $offset += 250) {
    $rows = [];
    for ($i = $offset + 1; $i <= $offset + 250; $i++) {
        $rows[] = ['id' => $i, 'country_id' => 1, 'active' => 1];
    }
    BenchmarkReference::query()->insert($rows);
}
$queries = 0;
DB::listen(function (QueryExecuted $event) use (&$queries): void {
    if ($event->connectionName === 'validation_benchmark') {
        $queries++;
    }
});

function measure(Closure $validate, int &$queries): array
{
    gc_collect_cycles();
    $queries = 0;
    memory_reset_peak_usage();
    $used = memory_get_usage();
    $start = hrtime(true);
    $value = null;
    $errors = [];
    try {
        $value = $validate();
    } catch (ValidationException $failure) {
        $errors = $failure->errors();
    }
    $ms = (hrtime(true) - $start) / 1e6;
    $memory = (memory_get_peak_usage() - $used) / 1024;
    ksort($errors);

    return ['ms' => $ms, 'memory' => $memory, 'queries' => $queries, 'value' => $value, 'errors' => $errors];
}

function median(array $samples, string $key): float
{
    $values = array_column($samples, $key);
    sort($values, SORT_NUMERIC);

    return $values[intdiv(count($values), 2)];
}

echo "| Case | Items | Laravel median ms | Fluent median ms | Laravel median peak KiB | Fluent median peak KiB | Laravel SQL | Fluent SQL |\n";
echo "| --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: |\n";
foreach ([10, 100, 1000, 10000] as $size) {
    $ids = range(1, $size);
    foreach (['flat', 'nested', 'geography', 'bulk', 'invalid'] as $case) {
        $nested = in_array($case, ['nested', 'geography', 'invalid'], true);
        $reference = in_array($case, ['geography', 'bulk'], true);
        $data = ['items' => $nested
            ? array_map(fn (int $id) => ['id' => $id, 'label' => $case === 'invalid' && $id % 4 === 0 ? [] : 'Item '.$id], $ids)
            : $ids];
        $native = ['items' => ['required', 'array', 'list', 'max:10000']];
        $fluentId = FluentRule::integer()->required()->min(1);
        $nativeId = ['required', 'integer', 'min:1'];
        if ($reference) {
            $nativeId[] = Rule::exists(BenchmarkReference::class, 'id')->where('country_id', 1)->where('active', 1);
        }
        if ($nested) {
            $native['items.*'] = ['array:id,label'];
            $native['items.*.id'] = $nativeId;
            $native['items.*.label'] = ['required', 'string', 'max:80'];
            $fluentItems = FluentRule::array(['id', 'label'])->children([
                'id' => $fluentId,
                'label' => FluentRule::string()->required()->max(80),
            ]);
        } else {
            $native['items.*'] = $nativeId;
            $fluentItems = $fluentId;
        }
        $fluent = RuleSet::from(['items' => FluentRule::list()->required()->max(10000)->each($fluentItems)]);
        $before = fn () => Validator::make($data, $native)->validate();
        $after = function () use ($data, $fluent, $nested, $reference): array {
            $result = $fluent->validate($data);
            if ($reference) {
                $values = $nested ? array_column($result['items'], 'id') : $result['items'];
                foreach (array_chunk($values, 500, preserve_keys: true) as $chunk) {
                    $missing = BatchedIds::missing($chunk, BenchmarkReference::query()->where(['country_id' => 1, 'active' => 1]));
                    if ($missing !== []) {
                        throw ValidationException::withMessages(array_fill_keys(
                            array_map(fn ($key) => 'items.'.$key.($nested ? '.id' : ''), $missing),
                            'Invalid reference.',
                        ));
                    }
                }
            }

            return $result;
        };

        if ($size === 10) {
            measure($before, $queries);
            measure($after, $queries);
        }
        $oldQueryBudget = $reference ? $size : 0;
        $newQueryBudget = $reference ? (int) ceil($size / 500) : 0;
        $oldSamples = $newSamples = [];
        for ($round = 0; $round < 3; $round++) {
            if ($round % 2 === 0) {
                $old = measure($before, $queries);
                $new = measure($after, $queries);
            } else {
                $new = measure($after, $queries);
                $old = measure($before, $queries);
            }
            if ($old['value'] !== $new['value'] || $old['errors'] !== $new['errors']
                || ($case === 'invalid' ? count($old['errors']) !== intdiv($size, 4) : $old['value'] !== $data)
                || $old['queries'] !== $oldQueryBudget || $new['queries'] !== $newQueryBudget) {
                throw new RuntimeException("Validation benchmark parity or query budget failed: {$case}/{$size}.");
            }
            $oldSamples[] = ['ms' => $old['ms'], 'memory' => $old['memory']];
            $newSamples[] = ['ms' => $new['ms'], 'memory' => $new['memory']];
            unset($old, $new);
        }
        printf("| %s | %d | %.2f | %.2f | %.0f | %.0f | %d | %d |\n", $case, $size,
            median($oldSamples, 'ms'), median($newSamples, 'ms'), median($oldSamples, 'memory'), median($newSamples, 'memory'),
            $oldQueryBudget, $newQueryBudget);
    }
}

echo "Validation benchmark verified\n";
