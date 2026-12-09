<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Administrator identity, admin level, account blocking and last login. Plain in-place columns only:
 * `users` is the parent of seven cascading foreign keys, so it must never be rebuilt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_admin')->default(false);
            $table->string('admin_level', 20)->nullable();
            $table->timestamp('blocked_at')->nullable();
            $table->string('blocked_reason', 500)->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->index('is_admin');
        });
    }

    public function down(): void
    {
        // SQLite cannot drop an indexed column.
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['is_admin']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['is_admin', 'admin_level', 'blocked_at', 'blocked_reason', 'last_login_at']);
        });
    }
};
