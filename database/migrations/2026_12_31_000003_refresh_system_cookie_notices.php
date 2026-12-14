<?php

use App\Services\ContentManagement\PlatformContentRevisions;
use Database\Seeders\PublicPoliciesSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(PublicPoliciesSeeder::class)->run(app(PlatformContentRevisions::class), existingOnly: true, only: 'cookies');
    }

    public function down(): void
    {
        // Preserve the published revision and any subsequent editorial changes.
    }
};
