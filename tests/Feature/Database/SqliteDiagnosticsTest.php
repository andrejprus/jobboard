<?php

namespace Tests\Feature\Database;

use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\SystemHealth\SqliteForeignKeyViolation;
use App\Models\SystemHealth\SqliteIndex;
use App\Models\SystemHealth\SqliteIndexColumn;
use App\Models\SystemHealth\SqliteIntegrityCheck;
use App\Models\Users\User;
use App\Support\SystemHealth\SqliteQueryPlan;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class SqliteDiagnosticsTest extends TestCase
{
    use DatabaseMigrations;

    public function test_integrity_checks_identify_an_orphan_without_repairing_it(): void
    {
        $this->assertTrue(SqliteIntegrityCheck::passes());
        $this->assertFalse(SqliteForeignKeyViolation::query()->exists());
        $orphanedCompany = Company::query()->max('id') + 1;
        $orphanedUser = User::query()->max('id') + 1;
        Schema::withoutForeignKeyConstraints(fn () => CompanyMember::query()->insert([
            'company_id' => $orphanedCompany, 'user_id' => $orphanedUser,
            'role' => 'viewer', 'permissions' => '[]', 'joined_at' => now(),
        ]));

        $this->assertTrue(SqliteIntegrityCheck::passes());
        $this->assertEqualsCanonicalizing([(new Company)->getTable(), (new User)->getTable()],
            SqliteForeignKeyViolation::query()->where('arg', (new CompanyMember)->getTable())->pluck('parent')->all());
        $this->assertSame(1, CompanyMember::query()->where('company_id', $orphanedCompany)->count());
    }

    public function test_index_details_and_plan_record_physical_key_order_and_sorting(): void
    {
        $application = new Application;
        $index = SqliteIndex::query()->where('arg', $application->getTable())
            ->where('name', 'applications_candidate_created_id')->firstOrFail();
        $columns = SqliteIndexColumn::query()->where('arg', $index->getAttribute('name'))->where('key', 1)->orderBy('seqno')->get();
        $this->assertSame(['user_id', 'created_at', 'id'], $columns->pluck('name')->all());
        $this->assertSame([0, 0, 0], $columns->pluck('desc')->all());

        $matching = $application->newQuery()->where('user_id', 1)->orderByDesc('created_at')->orderByDesc('id');
        $expected = ['table' => $application->getTable(), 'index' => $index->getAttribute('name')];
        $this->assertContains($expected, SqliteQueryPlan::inspect($matching)['indexes']);
        $this->assertFalse(SqliteQueryPlan::inspect($matching)['temporary_sort']);
        $this->assertTrue(SqliteQueryPlan::inspect($matching->reorder('status'))['temporary_sort']);
    }
}
