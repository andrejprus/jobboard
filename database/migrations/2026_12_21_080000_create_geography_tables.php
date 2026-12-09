<?php

use App\Support\Geography\GeographyNames;
use App\Support\Geography\ImportGeographyAttributes;
use App\Support\Geography\ImportGeographyCorrections;
use App\Support\Geography\ImportGeographyLegacyParents;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    private const TABLES = ['countries', 'regions', 'cities'];

    public function up(): void
    {
        DB::transaction(function (): void {
            Schema::create('countries', function (Blueprint $table): void {
                $table->id();
                $table->string('code', 2)->unique();
                $table->string('code_alpha3', 3)->nullable()->unique();
                $table->string('currency_code', 3)->nullable();
                $table->string('phone_code', 40)->nullable();
                $table->boolean('allows_direct_cities')->default(false);
                $table->string('legacy_code', 80)->nullable();
                $this->names($table);
                $table->index(['is_active', 'sort_order', 'name', 'id']);
            });

            Schema::create('regions', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('country_id')->constrained()->restrictOnDelete()->restrictOnUpdate();
                $table->string('code', 80)->nullable();
                $table->string('type', 48);
                $this->source($table);
                $this->names($table);
                $table->unique(['country_id', 'code']);
                $table->unique(['id', 'country_id']);
                $table->index(['country_id', 'is_active', 'sort_order', 'name', 'id'], 'regions_active_order');
                $table->index(['country_id', 'is_active', 'search_name'], 'regions_active_search');
            });

            Schema::create('cities', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('country_id')->constrained()->restrictOnDelete()->restrictOnUpdate();
                $table->foreignId('region_id')->nullable();
                $table->string('code', 80)->nullable();
                $table->string('type', 48);
                $table->double('latitude')->nullable();
                $table->double('longitude')->nullable();
                $table->unsignedBigInteger('population')->nullable();
                $table->string('timezone', 100)->nullable();
                $table->boolean('is_capital')->default(false);
                $table->boolean('is_regional_capital')->default(false);
                $this->source($table);
                $this->names($table);
                $table->foreign(['region_id', 'country_id'])->references(['id', 'country_id'])->on('regions')
                    ->restrictOnDelete()->restrictOnUpdate();
                $table->index(['region_id', 'name']);
                $table->index(['region_id', 'is_active', 'sort_order', 'name', 'id'], 'cities_region_active_order');
                $table->index(['country_id', 'is_active', 'sort_order', 'name', 'id'], 'cities_country_active_order');
                $table->index(['region_id', 'is_active', 'search_name'], 'cities_region_active_search');
                $table->index(['country_id', 'is_active', 'search_name'], 'cities_country_active_search');
            });

            $this->constraints();
            $this->moveLegacyReferences();
            foreach (['INSERT', 'UPDATE OF kind'] as $event) {
                $trigger = $event === 'INSERT' ? 'insert' : 'update';
                DB::unprepared("CREATE TRIGGER geography_registry_{$trigger} BEFORE $event ON reference_entries
                    WHEN NEW.kind IN ('countries', 'regions', 'cities')
                    BEGIN SELECT RAISE(ABORT, 'Use the canonical geography tables'); END");
            }
        });
    }

    private function source(Blueprint $table): void
    {
        $table->string('source', 48)->nullable();
        $table->string('external_id', 100)->nullable();
        $table->unique(['source', 'external_id']);
    }

    private function names(Blueprint $table): void
    {
        $table->string('name');
        $table->string('native_name');
        $table->string('slug')->index();
        $table->json('labels')->default('{}');
        $table->json('alternate_names')->default('[]');
        $table->text('description')->nullable();
        $table->string('search_name')->default('')->index();
        $table->text('search_aliases')->default('');
        $table->boolean('is_active')->default(true);
        $table->unsignedInteger('sort_order')->default(0);
        $table->timestamps();
    }

    private function constraints(): void
    {
        foreach (['INSERT', 'UPDATE'] as $event) {
            DB::unprepared("CREATE TRIGGER geography_cities_validate_$event BEFORE $event ON cities
                WHEN (NEW.region_id IS NULL AND (SELECT allows_direct_cities FROM countries WHERE id = NEW.country_id) <> 1)
                  OR (NEW.latitude IS NOT NULL AND NEW.latitude NOT BETWEEN -90 AND 90)
                  OR (NEW.longitude IS NOT NULL AND NEW.longitude NOT BETWEEN -180 AND 180)
                  OR (NEW.population IS NOT NULL AND (typeof(NEW.population) <> 'integer' OR NEW.population < 0))
                BEGIN SELECT RAISE(ABORT, 'Invalid city hierarchy or coordinates'); END");

            DB::unprepared("CREATE TRIGGER geography_countries_validate_$event BEFORE $event ON countries
                WHEN NEW.code NOT GLOB '[A-Z][A-Z]'
                  OR (NEW.code_alpha3 IS NOT NULL AND NEW.code_alpha3 NOT GLOB '[A-Z][A-Z][A-Z]')
                  OR (NEW.code = 'XK' AND NEW.code_alpha3 IS NOT NULL)
                BEGIN SELECT RAISE(ABORT, 'Invalid country codes'); END");

            DB::unprepared("CREATE TRIGGER geography_regions_validate_$event BEFORE $event ON regions
                WHEN (SELECT allows_direct_cities FROM countries WHERE id = NEW.country_id) = 1
                BEGIN SELECT RAISE(ABORT, 'Direct-city countries cannot have regions'); END");
        }

        DB::unprepared("CREATE TRIGGER geography_countries_protect_direct_cities
            BEFORE UPDATE OF allows_direct_cities ON countries
            WHEN NEW.allows_direct_cities <> 1
              AND EXISTS(SELECT 1 FROM cities WHERE country_id = OLD.id AND region_id IS NULL)
            BEGIN SELECT RAISE(ABORT, 'Country has direct cities'); END");
        DB::unprepared("CREATE TRIGGER geography_countries_protect_regions
            BEFORE UPDATE OF allows_direct_cities ON countries
            WHEN NEW.allows_direct_cities = 1
              AND EXISTS(SELECT 1 FROM regions WHERE country_id = OLD.id)
            BEGIN SELECT RAISE(ABORT, 'Country has regions'); END");

        // Historical business documents store the IDs without a foreign key.
        foreach (self::TABLES as $table) {
            DB::unprepared("CREATE TRIGGER geography_{$table}_retain BEFORE DELETE ON $table
                BEGIN SELECT RAISE(ABORT, 'Geography IDs are permanent; deactivate this entry'); END");

            $keyFields = $table === 'countries' ? 'id, code' : 'id';
            $codeChanged = $table === 'countries' ? ' OR NEW.code <> OLD.code' : '';
            DB::unprepared("CREATE TRIGGER geography_{$table}_protect_identity BEFORE UPDATE OF $keyFields ON $table
                WHEN NEW.id <> OLD.id$codeChanged
                BEGIN SELECT RAISE(ABORT, 'Geography identities are permanent'); END");
        }
    }

    private function moveLegacyReferences(): void
    {
        $legacy = DB::table('reference_entries')->whereIn('kind', self::TABLES)->orderBy('id')->get()->groupBy('kind');
        $countryForRegion = [];
        $countryCodes = [];
        $directCountries = [];
        $regionCountries = collect($legacy->get('regions', []))->groupBy('parent_id');

        // Advance the new sequences before assigning IDs to previously missing official regions.
        $sequence = (int) DB::table('sqlite_sequence')->where('name', 'reference_entries')->value('seq');
        foreach (self::TABLES as $table) {
            DB::table('sqlite_sequence')->updateOrInsert(['name' => $table], ['seq' => $sequence]);
        }

        foreach ($legacy->get('countries', []) as $entry) {
            $code = strtoupper($entry->code);
            $countryCodes[$entry->id] = $code;
            $directCountries[$entry->id] = in_array($code, ['MC', 'VA'], true) && ! $regionCountries->has($entry->id);
            DB::table('countries')->insert([
                ...$this->legacyNames($entry), 'code' => $code, 'legacy_code' => $entry->code,
                'allows_direct_cities' => $directCountries[$entry->id],
            ]);
        }

        foreach ($legacy->get('regions', []) as $entry) {
            $country = $entry->parent_id;
            if (! isset($countryCodes[$country])) {
                throw new RuntimeException("Legacy region {$entry->id} requires a valid country before migration.");
            }
            $countryForRegion[$entry->id] = $country;
            DB::table('regions')->insert([
                ...$this->legacyNames($entry), 'country_id' => $country, 'code' => $entry->code,
                'type' => 'region', 'source' => 'legacy', 'external_id' => (string) $entry->id,
            ]);
        }

        $legacyCities = collect($legacy->get('cities', []));
        $fromCountry = $legacyCities->filter(fn (object $entry): bool => isset($countryCodes[$entry->parent_id])
            && ! $directCountries[$entry->parent_id])->groupBy('parent_id');
        $resolved = $this->resolveLegacyCities($fromCountry, $countryCodes);

        foreach ($legacyCities as $entry) {
            $region = $resolved[$entry->id] ?? (isset($countryForRegion[$entry->parent_id]) ? $entry->parent_id : null);
            $country = $countryForRegion[$entry->parent_id] ?? $entry->parent_id;
            if (! isset($countryCodes[$country])) {
                throw new RuntimeException("Legacy city {$entry->id} requires a valid administrative parent before migration.");
            }
            DB::table('cities')->insert([
                ...$this->legacyNames($entry), 'country_id' => $country, 'region_id' => $region, 'code' => $entry->code,
                'type' => 'settlement', 'source' => 'legacy', 'external_id' => (string) $entry->id,
            ]);
            if (isset($resolved[$entry->id])) {
                ImportGeographyCorrections::city($entry->id, $region);
            }
        }

        foreach (array_reverse(self::TABLES) as $table) {
            DB::table('reference_entries')->where('kind', $table)->delete();
        }
    }

    private function resolveLegacyCities(iterable $citiesByCountry, array $countryCodes): array
    {
        $resolved = [];
        $resolver = new ImportGeographyLegacyParents;
        foreach ($citiesByCountry as $countryId => $cities) {
            $source = $resolver->resolve($countryCodes[$countryId], $cities);
            $regions = DB::table('regions')->where('country_id', $countryId)->get();
            $ids = [];
            foreach ($source as $cityId => $area) {
                $code = $area['code'];
                if (! isset($ids[$code])) {
                    $sameCode = $regions->filter(fn (object $row): bool => strtoupper($row->code) === $code);
                    $name = GeographyNames::normalize($area['name']);
                    $sameName = $regions->where('search_name', $name);
                    $matches = $sameCode->isNotEmpty() ? $sameCode : $sameName;
                    if ($matches->count() > 1) {
                        throw new RuntimeException("Ambiguous legacy region for official code {$code}.");
                    }

                    $ids[$code] = $matches->first()?->id ?? DB::table('regions')->insertGetId([
                        'country_id' => $countryId,
                        ...ImportGeographyAttributes::region($area),
                        ...ImportGeographyAttributes::names($area, null, [$code]),
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                $resolved[$cityId] = (int) $ids[$code];
            }
        }

        return $resolved;
    }

    private function legacyNames(object $entry): array
    {
        $labels = json_decode($entry->labels, true, flags: JSON_THROW_ON_ERROR);

        return [
            'id' => $entry->id, 'name' => $entry->name, 'native_name' => $entry->name,
            'slug' => Str::slug($entry->name) ?: $entry->code,
            'labels' => $entry->labels, 'description' => $entry->description,
            'search_name' => GeographyNames::normalize($entry->name),
            'search_aliases' => GeographyNames::aliases([$entry->code, ...array_filter($labels, is_string(...))]),
            'is_active' => $entry->active, 'sort_order' => $entry->sort_order,
            'created_at' => $entry->created_at, 'updated_at' => $entry->updated_at,
        ];
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            if (DB::table('countries')->whereNull('legacy_code')->orWhereNotNull('code_alpha3')->exists()
                || DB::table('regions')->whereRaw("COALESCE(source, '') <> 'legacy'")->exists()
                || DB::table('cities')->whereRaw("COALESCE(source, '') <> 'legacy'")->exists()) {
                throw new RuntimeException('Imported geography would lose data in the legacy schema.');
            }

            DB::unprepared('DROP TRIGGER geography_registry_insert');
            DB::unprepared('DROP TRIGGER geography_registry_update');
            foreach (self::TABLES as $table) {
                foreach (DB::table($table)->orderBy('id')->cursor() as $entry) {
                    DB::table('reference_entries')->insert([
                        'id' => $entry->id, 'kind' => $table, 'code' => $entry->legacy_code ?? $entry->code,
                        'name' => $entry->name, 'labels' => $entry->labels, 'description' => $entry->description,
                        'parent_id' => $entry->region_id ?? $entry->country_id ?? null,
                        'active' => $entry->is_active, 'sort_order' => $entry->sort_order,
                        'created_at' => $entry->created_at, 'updated_at' => $entry->updated_at,
                    ]);
                }
            }

            foreach (array_reverse(self::TABLES) as $table) {
                Schema::drop($table);
            }
        });
    }
};
