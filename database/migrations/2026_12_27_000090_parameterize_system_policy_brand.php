<?php

use App\Services\ContentManagement\PlatformContentRevisions;
use Database\Seeders\PublicPoliciesSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(PublicPoliciesSeeder::class)->run(app(PlatformContentRevisions::class), existingOnly: true);
    }

    public function down(): void
    {
        // Published revisions and the registration history remain available after rollback.
    }
};
