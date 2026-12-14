<?php

use App\Models\Settings\PlatformSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasIndex('users', ['is_demo', 'id'])) {
            Schema::table('users', static fn (Blueprint $table) => $table->dropIndex(['is_demo', 'id']));
        }
        if (Schema::hasColumn('users', 'is_demo')) {
            Schema::table('users', static fn (Blueprint $table) => $table->dropColumn('is_demo'));
        }
        if (Schema::hasColumn('company_profiles', 'demo_profile_seeded_at')) {
            Schema::table('company_profiles', static fn (Blueprint $table) => $table->dropColumn('demo_profile_seeded_at'));
        }
        PlatformSetting::query()->where('key', 'max_active_jobs_per_employer')->delete();
    }

    public function down(): void
    {
        Schema::table('users', static function (Blueprint $table): void {
            $table->boolean('is_demo')->default(false);
            $table->index(['is_demo', 'id']);
        });
        Schema::table('company_profiles', static fn (Blueprint $table) => $table->timestamp('demo_profile_seeded_at')->nullable());
    }
};
