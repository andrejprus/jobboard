<?php

namespace Tests\Feature;

use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\Jobs\JobListing;
use App\Models\Jobs\JobSkill;
use App\Models\Messaging\Conversation;
use App\Models\Messaging\Message;
use App\Models\Notifications\ResumeAlert;
use App\Models\Skills\Skill;
use App\Models\Skills\SkillSynonym;
use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MigrationTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<string> */
    private function tables(): array
    {
        return [
            (new User)->getTable(),
            config('auth.passwords.users.table'),
            config('session.table'),
            config('cache.stores.database.table'),
            config('cache.stores.database.lock_table'),
            config('queue.connections.database.table'),
            config('queue.batching.table'),
            config('queue.failed.table'),
            (new Company)->getTable(),
            (new Category)->getTable(),
            (new JobType)->getTable(),
            (new JobListing)->getTable(),
            (new Application)->getTable(),
            (new User)->tokens()->getRelated()->getTable(),
            (new ResumeAlert)->getTable(),
            (new Skill)->getTable(),
            (new SkillSynonym)->getTable(),
            (new User)->skills()->getTable(),
            (new JobSkill)->getTable(),
            (new Conversation)->getTable(),
            (new Message)->getTable(),
        ];
    }

    public function test_all_migrations_roll_back_and_run_again(): void
    {
        foreach ($this->tables() as $table) {
            $this->assertTrue(Schema::hasTable($table), "{$table} should exist after migrating");
        }

        $this->artisan('migrate:reset')->assertSuccessful();
        foreach ($this->tables() as $table) {
            $this->assertFalse(Schema::hasTable($table), "{$table} should be dropped by its migration's down()");
        }

        $this->artisan('migrate')->assertSuccessful();
        foreach ($this->tables() as $table) {
            $this->assertTrue(Schema::hasTable($table), "{$table} should exist after migrating again");
        }
        $this->assertTrue(Schema::hasColumns((new User)->getTable(), ['role']));
        $this->assertTrue(Schema::hasColumns((new JobListing)->getTable(), ['company_id', 'category_id', 'job_type_id', 'slug', 'status']));
        $this->assertTrue(Schema::hasColumns((new Message)->getTable(), ['conversation_id', 'sender_id', 'content', 'read_at']));
    }
}
