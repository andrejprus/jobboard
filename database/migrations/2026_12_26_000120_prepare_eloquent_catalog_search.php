<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const GEOGRAPHY = ['countries' => 'country', 'regions' => 'region', 'cities' => 'city'];

    public function up(): void
    {
        foreach (self::GEOGRAPHY as $table => $kind) {
            Schema::table($table, function (Blueprint $schema) use ($kind): void {
                $schema->string('directory_kind')->default($kind);
            });
        }

        foreach (['reference_entries' => 'labels', 'reference_source_records' => 'metadata'] as $table => $column) {
            Schema::table($table, function (Blueprint $schema): void {
                $schema->text('search_terms')->default('');
            });
            $model = new class extends Model
            {
                public $timestamps = false;
            };
            $model->setTable($table);
            $model->newQuery()->whereNotNull($column)->select(['id', $column])->lazyById(500)
                ->each(function (Model $row) use ($column): void {
                    $decoded = json_decode($row->getAttribute($column) ?: '{}', true, flags: JSON_THROW_ON_ERROR);
                    $terms = $column === 'labels' ? $decoded : ($decoded['synonyms'] ?? []);
                    $flattened = implode("\x1f", array_unique(array_filter(Arr::flatten($terms ?? []), is_string(...))));
                    if ($flattened !== '') {
                        $row->newQuery()->whereKey($row->getKey())->update(['search_terms' => $flattened]);
                    }
                });
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::GEOGRAPHY) as $table) {
            Schema::table($table, fn (Blueprint $schema) => $schema->dropColumn('directory_kind'));
        }
        foreach (['reference_entries', 'reference_source_records'] as $table) {
            Schema::table($table, fn (Blueprint $schema) => $schema->dropColumn('search_terms'));
        }
    }
};
