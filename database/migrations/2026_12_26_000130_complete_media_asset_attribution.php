<?php

use App\Models\Media\MediaAsset;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $table = (new MediaAsset)->getTable();
        $missing = array_diff(['license_url', 'source_url', 'attribution'], Schema::getColumnListing($table));
        if ($missing === []) {
            return;
        }

        Schema::table($table, function (Blueprint $schema) use ($missing): void {
            foreach ($missing as $column) {
                $schema->string($column)->nullable();
            }
        });
    }

    public function down(): void
    {
        // Keep attribution already present in fresh installations and any credits added since upgrading.
    }
};
