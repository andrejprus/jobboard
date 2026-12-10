<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('ALTER TABLE company_members ADD COLUMN department_id INTEGER NULL REFERENCES job_form_departments(id) ON DELETE SET NULL');
            foreach (['insert' => 'INSERT', 'update' => 'UPDATE OF company_id, department_id'] as $name => $event) {
                DB::unprepared("CREATE TRIGGER guard_team_department_{$name} BEFORE {$event} ON company_members
                    WHEN NEW.department_id IS NOT NULL AND NEW.company_id <> (SELECT company_id FROM job_form_departments WHERE id = NEW.department_id)
                    BEGIN SELECT RAISE(ABORT, 'Inconsistent team department'); END");
            }
            DB::unprepared("CREATE TRIGGER guard_team_department_parent BEFORE UPDATE OF company_id ON job_form_departments
                WHEN NEW.company_id <> OLD.company_id AND EXISTS (SELECT 1 FROM company_members WHERE department_id = OLD.id)
                BEGIN SELECT RAISE(ABORT, 'Inconsistent team department'); END");
            DB::unprepared("CREATE TRIGGER guard_team_owner_delete BEFORE DELETE ON users
                WHEN EXISTS (SELECT 1 FROM companies WHERE user_id = OLD.id)
                BEGIN SELECT RAISE(ABORT, 'Company ownership must be transferred'); END");
        } else {
            Schema::table('company_members', function (Blueprint $table): void {
                $table->foreignId('department_id')->nullable()->constrained('job_form_departments')->nullOnDelete();
            });
        }

        Schema::create('company_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('email');
            $table->string('role', 32);
            $table->char('token_hash', 64)->unique();
            $table->json('member_data');
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'user_id']);
            $table->index(['company_id', 'updated_at', 'id']);
        });

        Schema::table('recruitment_cases', fn (Blueprint $table) => $table->index(['company_id', 'assigned_to', 'id'], 'recruitment_cases_assignee'));
        Schema::table('recruitment_activities', fn (Blueprint $table) => $table->index(
            ['company_id', 'subject_type', 'id'], 'recruitment_activities_team_history',
        ));
    }

    public function down(): void
    {
        Schema::table('recruitment_activities', fn (Blueprint $table) => $table->dropIndex('recruitment_activities_team_history'));
        Schema::table('recruitment_cases', fn (Blueprint $table) => $table->dropIndex('recruitment_cases_assignee'));
        Schema::dropIfExists('company_invitations');

        if (DB::getDriverName() === 'sqlite') {
            foreach (['guard_team_owner_delete', 'guard_team_department_parent', 'guard_team_department_update', 'guard_team_department_insert'] as $trigger) {
                DB::statement("DROP TRIGGER IF EXISTS {$trigger}");
            }
            DB::statement('ALTER TABLE company_members DROP COLUMN department_id');

            return;
        }

        Schema::table('company_members', fn (Blueprint $table) => $table->dropConstrainedForeignId('department_id'));
    }
};
