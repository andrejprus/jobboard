<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const APPLICATION_COMPANY_TABLES = [
        'recruitment_cases', 'recruitment_stage_transitions', 'recruitment_interviews', 'recruitment_offers',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        DB::transaction(function (): void {
            $relations = $this->relations();
            foreach ($relations as $table => [, $mismatch]) {
                if (DB::scalar("SELECT EXISTS (SELECT 1 FROM {$table} AS existing WHERE {$mismatch('existing')})")) {
                    throw new RuntimeException("Inconsistent company relations in {$table}. Review the existing data before retrying this migration.");
                }
            }

            foreach ($relations as $table => [$columns, $mismatch]) {
                $this->guard("guard_company_insert_{$table}", 'INSERT', $table, $mismatch('NEW'));
                $this->guard("guard_company_update_{$table}", 'UPDATE OF '.implode(', ', $columns), $table, $mismatch('NEW'));
            }

            foreach ($this->parentChanges() as $table => [$column, $mismatch]) {
                $this->guard("guard_company_parent_{$table}", "UPDATE OF {$column}", $table,
                    "NEW.{$column} IS NOT OLD.{$column} AND ({$mismatch})");
            }
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        foreach (array_keys($this->relations()) as $table) {
            DB::statement("DROP TRIGGER IF EXISTS guard_company_insert_{$table}");
            DB::statement("DROP TRIGGER IF EXISTS guard_company_update_{$table}");
        }
        foreach (array_keys($this->parentChanges()) as $table) {
            DB::statement("DROP TRIGGER IF EXISTS guard_company_parent_{$table}");
        }
    }

    /** @return array<string, array{list<string>, Closure(string): string}> */
    private function relations(): array
    {
        $applicationCompany = fn (string $row): string => $this->jobCompany($this->applicationJob($row));

        return array_fill_keys(self::APPLICATION_COMPANY_TABLES, [
            ['application_id', 'company_id'],
            fn (string $row): string => $applicationCompany($row)." <> {$row}.company_id",
        ]) + [
            'company_member_jobs' => [
                ['company_member_id', 'job_id'],
                fn (string $row): string => "(SELECT company_id FROM company_members WHERE id = {$row}.company_member_id) <> "
                    .$this->jobCompany("{$row}.job_id"),
            ],
            'recruitment_job_details' => [
                ['job_id', 'company_id'],
                fn (string $row): string => $this->jobCompany("{$row}.job_id")." <> {$row}.company_id",
            ],
            'recruitment_talent_entries' => [
                ['list_id', 'application_id'],
                fn (string $row): string => "(SELECT company_id FROM recruitment_talent_lists WHERE id = {$row}.list_id) <> "
                    .$applicationCompany($row),
            ],
            'recruitment_scorecards' => [
                ['template_id', 'application_id'],
                fn (string $row): string => "(SELECT company_id FROM recruitment_scorecard_templates WHERE id = {$row}.template_id) <> "
                    .$applicationCompany($row),
            ],
            'recruitment_tasks' => [
                ['job_id', 'application_id', 'company_id'],
                fn (string $row): string => $this->jobCompany("{$row}.job_id")." <> {$row}.company_id OR "
                    .$applicationCompany($row)." <> {$row}.company_id OR "
                    .$this->applicationJob($row)." <> {$row}.job_id",
            ],
        ];
    }

    /** @return array<string, array{string, string}> */
    private function parentChanges(): array
    {
        $jobLinks = 'EXISTS (SELECT 1 FROM company_member_jobs WHERE job_id = OLD.id)
            OR EXISTS (SELECT 1 FROM recruitment_job_details WHERE job_id = OLD.id)
            OR EXISTS (SELECT 1 FROM recruitment_tasks WHERE job_id = OLD.id)
            OR EXISTS (SELECT 1 FROM applications WHERE job_id = OLD.id AND ('.$this->applicationLinks('applications.id').'))';

        $applicationLinks = $this->jobCompany('OLD.job_id').' <> '.$this->jobCompany('NEW.job_id')
            .' AND ('.$this->applicationLinks('OLD.id').')'
            .' OR EXISTS (SELECT 1 FROM recruitment_tasks WHERE application_id = OLD.id AND job_id <> NEW.job_id)';

        return [
            'job_listings' => ['company_id', $jobLinks],
            'applications' => ['job_id', $applicationLinks],
            'company_members' => ['company_id', 'EXISTS (SELECT 1 FROM company_member_jobs WHERE company_member_id = OLD.id)'],
            'recruitment_talent_lists' => ['company_id', 'EXISTS (SELECT 1 FROM recruitment_talent_entries WHERE list_id = OLD.id)'],
            'recruitment_scorecard_templates' => ['company_id', 'EXISTS (SELECT 1 FROM recruitment_scorecards WHERE template_id = OLD.id)'],
        ];
    }

    private function applicationLinks(string $id): string
    {
        return implode(' OR ', array_map(
            static fn (string $table): string => "EXISTS (SELECT 1 FROM {$table} WHERE application_id = {$id})",
            [...self::APPLICATION_COMPANY_TABLES, 'recruitment_talent_entries', 'recruitment_scorecards', 'recruitment_tasks'],
        ));
    }

    private function applicationJob(string $row): string
    {
        return "(SELECT job_id FROM applications WHERE id = {$row}.application_id)";
    }

    private function jobCompany(string $job): string
    {
        return "(SELECT company_id FROM job_listings WHERE id = {$job})";
    }

    private function guard(string $name, string $operation, string $table, string $mismatch): void
    {
        DB::unprepared("CREATE TRIGGER {$name} BEFORE {$operation} ON {$table} WHEN {$mismatch}
            BEGIN SELECT RAISE(ABORT, 'Inconsistent company relation in {$table}'); END");
    }
};
