<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $catalogs = require database_path('data/localization/search-filter-labels.php');

        DB::transaction(function () use ($catalogs): void {
            foreach ($catalogs as $kind => $defaults) {
                $nativeTable = match ($kind) {
                    'categories' => 'categories',
                    'employment_types' => 'job_types',
                    default => null,
                };
                $entries = DB::table('reference_entries as registry')
                    ->select(['registry.id', 'registry.code', 'registry.name', 'registry.labels'])
                    ->where('registry.kind', $kind)
                    ->whereIn('registry.code', array_keys($defaults));
                if ($nativeTable !== null) {
                    $entries->join("{$nativeTable} as native", 'native.id', '=', 'registry.native_id')
                        ->addSelect(['native.slug as native_code', 'native.name as native_name']);
                }

                foreach ($entries->lockForUpdate()->get() as $entry) {
                    $source = $defaults[$entry->code] ?? null;
                    if ($source === null || $entry->name !== $source['name']) {
                        continue;
                    }
                    if ($nativeTable !== null && ($entry->native_code !== $entry->code || $entry->native_name !== $entry->name)) {
                        continue;
                    }

                    $labels = json_decode($entry->labels, true, flags: JSON_THROW_ON_ERROR);
                    if (! is_array($labels)) {
                        continue;
                    }
                    $missing = array_diff_key($source['labels'], array_change_key_case($labels));
                    if ($missing !== []) {
                        DB::table('reference_entries')->where('id', $entry->id)->update([
                            'labels' => json_encode($labels + $missing, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        ]);
                    }
                }
            }
        });
    }

    public function down(): void
    {
        // Сохраняем дополненные подписи, так как администратор уже мог их отредактировать.
    }
};
