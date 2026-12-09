<?php

declare(strict_types=1);

use App\Validation\BatchedIds;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\RuleSet;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// This connection is created specifically for the benchmark and never reads the configured database.
config(['database.default' => 'validation_benchmark', 'database.connections.validation_benchmark' => [
    'driver' => 'sqlite', 'database' => ':memory:', 'foreign_key_constraints' => true,
]]);
$db = DB::connection('validation_benchmark');
$db->statement('CREATE TABLE benchmark_references (id INTEGER PRIMARY KEY, country_id INTEGER, active INTEGER)');
for ($offset = 0; $offset < 10000; $offset += 250) {
    $rows = [];
    for ($i = $offset + 1; $i <= $offset + 250; $i++) {
        $rows[] = ['id' => $i, 'country_id' => 1, 'active' => 1];
    }
    $db->table('benchmark_references')->insert($rows);
}
$queries = 0;
DB::listen(function (QueryExecuted $event) use (&$queries): void {
    if ($event->connectionName === 'validation_benchmark') {
        $queries++;
    }
});

echo "| Case | Items | Laravel ms | Fluent ms | Laravel peak KiB | Fluent peak KiB | Laravel SQL | Fluent SQL |\n";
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
            $nativeId[] = Rule::exists('benchmark_references', 'id')->where('country_id', 1)->where('active', 1);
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
        $after = function () use ($data, $fluent, $nested, $reference, $db): array {
            $result = $fluent->validate($data);
            if ($reference) {
                $values = $nested ? array_column($result['items'], 'id') : $result['items'];
                foreach (array_chunk($values, 500, preserve_keys: true) as $chunk) {
                    $missing = BatchedIds::missing($chunk, $db->table('benchmark_references')->where(['country_id' => 1, 'active' => 1]));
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

        $results = [];
        foreach ([$before, $after] as $validate) {
            gc_collect_cycles();
            $queries = 0;
            memory_reset_peak_usage();
            $used = memory_get_usage();
            $start = hrtime(true);
            try {
                $value = $validate();
                $signature = [count($value['items']), []];
            } catch (ValidationException $failure) {
                $signature = [0, array_keys($failure->errors())];
            }
            $results[] = [
                'ms' => (hrtime(true) - $start) / 1e6,
                'memory' => (memory_get_peak_usage() - $used) / 1024,
                'queries' => $queries,
                'signature' => $signature,
            ];
            unset($value);
        }
        [$old, $new] = $results;
        if ($old['signature'] !== $new['signature']
            || $old['signature'][0] !== ($case === 'invalid' ? 0 : $size)
            || $reference && ($old['queries'] !== $size || $new['queries'] !== (int) ceil($size / 500))) {
            throw new RuntimeException("Validation benchmark parity or query budget failed: {$case}/{$size}.");
        }
        printf("| %s | %d | %.2f | %.2f | %.0f | %.0f | %d | %d |\n", $case, $size,
            $old['ms'], $new['ms'], $old['memory'], $new['memory'], $old['queries'], $new['queries']);
    }
}

echo "Validation benchmark verified\n";
