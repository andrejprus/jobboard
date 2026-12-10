<?php

use App\Support\SalaryAmounts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            foreach ($this->columns() as $table => $fields) {
                Schema::table($table, function (Blueprint $blueprint) use ($fields): void {
                    foreach ($fields as $field) {
                        $blueprint->unsignedBigInteger($field)->nullable();
                    }
                });
            }

            foreach (['job_form_details' => 'job_id', 'job_form_drafts' => 'id'] as $table => $key) {
                $this->backfill($table, $key, 'data', SalaryAmounts::jobForm(...));
            }
            $this->backfill('candidate_profiles', 'id', 'data', SalaryAmounts::profile(...));
            $this->backfill('job_listings', 'id', 'matching_requirements', fn (array $requirements): array => [
                'matching_salary_max_minor' => SalaryAmounts::matching($requirements),
            ]);
        }, attempts: 3);
    }

    public function down(): void
    {
        foreach ($this->columns() as $table => $fields) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn($fields));
        }
    }

    private function columns(): array
    {
        return [
            'job_form_details' => ['salary_min_minor', 'salary_max_minor'],
            'job_form_drafts' => ['salary_min_minor', 'salary_max_minor'],
            'candidate_profiles' => ['expected_salary_min_minor', 'expected_salary_max_minor'],
            'job_listings' => ['matching_salary_max_minor'],
        ];
    }

    private function backfill(string $table, string $key, string $document, Closure $amounts): void
    {
        $columns = $this->columns()[$table];
        $row = '('.implode(', ', array_fill(0, count($columns) + 1, '?')).')';
        $valuesColumns = implode(', ', ['record_id', ...$columns]);
        $assignments = implode(', ', $columns);

        DB::table($table)->select($key, $document)->whereNotNull($document)
            ->chunkById(250, function ($records) use ($table, $key, $document, $amounts, $columns, $row, $valuesColumns, $assignments): void {
                $values = $bindings = [];
                foreach ($records as $record) {
                    $data = json_decode($record->{$document}, true);
                    if (! is_array($data)) {
                        continue;
                    }
                    $minor = $amounts($data);
                    if (array_filter($minor, static fn (?int $value): bool => $value !== null) === []) {
                        continue;
                    }
                    $values[] = $row;
                    $bindings[] = $record->{$key};
                    foreach ($columns as $column) {
                        $bindings[] = $minor[$column];
                    }
                }
                if ($values !== []) {
                    $rows = implode(', ', $values);
                    DB::update("WITH amounts ($valuesColumns) AS (VALUES $rows)
                        UPDATE $table SET ($assignments) = (SELECT $assignments FROM amounts WHERE record_id = $table.$key)
                        WHERE $key IN (SELECT record_id FROM amounts)", $bindings);
                }
            }, $key);
    }
};
