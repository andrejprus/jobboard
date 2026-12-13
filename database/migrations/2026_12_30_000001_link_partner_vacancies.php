<?php

use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\PartnerVacancy;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LINKS = [
        'country_id' => Country::class,
        'region_id' => Region::class,
        'city_id' => City::class,
        'category_id' => Category::class,
        'subcategory_id' => ReferenceEntry::class,
        'profession_id' => ReferenceEntry::class,
    ];

    public function up(): void
    {
        Schema::table((new PartnerVacancy)->getTable(), function (Blueprint $table): void {
            foreach (self::LINKS as $field => $model) {
                $table->foreignIdFor($model, $field)->nullable()->constrained()->nullOnDelete();
                $table->index([$field, 'listed', 'expires_on']);
            }
        });
    }

    public function down(): void
    {
        Schema::table((new PartnerVacancy)->getTable(), function (Blueprint $table): void {
            foreach (array_keys(self::LINKS) as $field) {
                $table->dropForeign([$field]);
                $table->dropIndex([$field, 'listed', 'expires_on']);
            }
            $table->dropColumn(array_keys(self::LINKS));
        });
    }
};
