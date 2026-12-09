<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite' || ! DB::table('pragma_module_list')->where('name', 'fts5')->exists()) {
            return;
        }

        DB::unprepared("CREATE VIRTUAL TABLE geography_city_search USING fts5(
            search_name, search_aliases, content='cities', content_rowid='id', prefix='2 3'
        )");

        DB::unprepared("CREATE TRIGGER geography_city_search_insert AFTER INSERT ON cities BEGIN
            INSERT INTO geography_city_search(rowid, search_name, search_aliases)
            VALUES (new.id, new.search_name, new.search_aliases);
        END");
        DB::unprepared("CREATE TRIGGER geography_city_search_update AFTER UPDATE OF search_name, search_aliases ON cities
        WHEN old.search_name <> new.search_name OR old.search_aliases <> new.search_aliases BEGIN
            INSERT INTO geography_city_search(geography_city_search, rowid, search_name, search_aliases)
            VALUES ('delete', old.id, old.search_name, old.search_aliases);
            INSERT INTO geography_city_search(rowid, search_name, search_aliases)
            VALUES (new.id, new.search_name, new.search_aliases);
        END");
        DB::unprepared("CREATE TRIGGER geography_city_search_delete AFTER DELETE ON cities BEGIN
            INSERT INTO geography_city_search(geography_city_search, rowid, search_name, search_aliases)
            VALUES ('delete', old.id, old.search_name, old.search_aliases);
        END");
        DB::statement("INSERT INTO geography_city_search(geography_city_search) VALUES ('rebuild')");
    }

    public function down(): void
    {
        foreach (['insert', 'update', 'delete'] as $event) {
            DB::statement("DROP TRIGGER IF EXISTS geography_city_search_{$event}");
        }
        DB::statement('DROP TABLE IF EXISTS geography_city_search');
    }
};
