<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $languages = [
            'en' => 'English',
            'lt' => 'Lietuvių',
            'lv' => 'Latviešu',
            'et' => 'Eesti',
            'ru' => 'Русский',
            'pl' => 'Polski',
            'uk' => 'Українська',
            'de' => 'Deutsch',
            'fr' => 'Français',
            'es' => 'Español',
            'it' => 'Italiano',
            'pt' => 'Português',
        ];
        $timestamp = now();
        $rows = [];

        foreach ($languages as $code => $name) {
            $rows[] = [
                'code' => $code,
                'name' => $name,
                'active' => true,
                'is_default' => false,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ];
        }

        DB::table('managed_languages')->insertOrIgnore($rows);
    }

    public function down(): void
    {
        // Registered languages can have administrator settings and dependent translations or content.
    }
};
