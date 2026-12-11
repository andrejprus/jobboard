import hashlib
import json
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path


ROOT = Path(__file__).resolve().parents[2]
VERIFIER = ROOT / "tools/geography/verify_installed.py"
PHP_VERIFIER = VERIFIER.with_name("verify-installed-eloquent.php")
FIXTURE = r"""
require $argv[1];

use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\JobCategories\ReferenceEntry;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Schema\Blueprint;

$database = new Manager;
$database->addConnection(['driver' => 'sqlite', 'database' => $argv[2], 'foreign_key_constraints' => false]);
$database->bootEloquent();
$schema = $database->getDatabaseManager()->connection()->getSchemaBuilder();

$schema->create((new Country)->getTable(), static function (Blueprint $table): void {
    $table->id();
    $table->string('code')->unique();
    $table->boolean('allows_direct_cities')->default(false);
    $table->timestamps();
});
$schema->create((new Region)->getTable(), static function (Blueprint $table): void {
    $table->id();
    $table->foreignId('country_id')->constrained((new Country)->getTable());
    $table->string('code')->unique();
    $table->string('source')->nullable();
    $table->string('external_id')->nullable();
});
$schema->create((new City)->getTable(), static function (Blueprint $table): void {
    $table->id();
    $table->foreignId('country_id')->constrained((new Country)->getTable());
    $table->foreignId('region_id')->nullable()->constrained((new Region)->getTable());
    $table->string('name');
    $table->string('type')->default('city');
    $table->string('source')->nullable();
    $table->string('external_id')->nullable();
});
$schema->create((new ReferenceEntry)->getTable(), static function (Blueprint $table): void {
    $table->id();
    $table->string('kind');
});

$fixture = json_decode($argv[3], true, flags: JSON_THROW_ON_ERROR);
Country::query()->insert($fixture['countries']);
foreach ($fixture['regions'] as $region) {
    $countryId = Country::query()->where('code', $region['country_code'])->firstOrFail()->getKey();
    Region::query()->insert(['country_id' => $countryId, 'code' => $region['code'],
        'source' => $region['source'], 'external_id' => $region['external_id']]);
}
foreach ($fixture['cities'] as $city) {
    $countryId = Country::query()->where('code', $city['country_code'])->firstOrFail()->getKey();
    $regionId = $city['region_code'] === null ? null : Region::query()->where('code', $city['region_code'])->firstOrFail()->getKey();
    City::query()->insert(['country_id' => $countryId, 'region_id' => $regionId, 'name' => $city['name'],
        'source' => $city['source'], 'external_id' => $city['external_id']]);
}
if ($fixture['duplicate_catalog']) {
    ReferenceEntry::query()->insert(['kind' => 'countries']);
}
"""


class VerifyInstalledTest(unittest.TestCase):
    def setUp(self):
        temporary = tempfile.TemporaryDirectory()
        self.addCleanup(temporary.cleanup)
        self.directory = Path(temporary.name)
        self.database = self.directory / "fixture ?mode=memory# catalog.sqlite"
        self.data = self.directory / "release"
        self.data.mkdir()
        self.controls = [
            ("LT", "LT-VL", "Vilnius"),
            ("LT", "LT-KU", "Kaunas"),
            ("LT", "LT-KL", "Klaipėda"),
            ("PL", "PL-14", "Warszawa"),
            ("DE", "DE-BY", "München"),
        ]
        self.regions = [
            dict(country_code=country, code=region, source="fixture", external_id=region)
            for country, region, _ in self.controls
        ]
        self.cities = [
            dict(country_code=country, region_code=region, name=name, source="fixture", external_id=name)
            for country, region, name in self.controls
        ] + [dict(country_code="VA", region_code=None, name="Vatican City", source="fixture", external_id="Vatican")]
        self.countries = [dict(code=code, allows_direct_cities=(code == "VA")) for code in ("LT", "PL", "DE", "VA")]
        self.create_release()

    def create_release(self):
        manifest = {}

        def store(filename, rows):
            path = self.data / filename
            path.parent.mkdir(parents=True, exist_ok=True)
            data = "".join(json.dumps(row, ensure_ascii=False) + "\n" for row in rows) if filename.endswith(".jsonl") else json.dumps(rows, ensure_ascii=False)
            path.write_text(data, encoding="utf-8")
            manifest[filename] = dict(records=len(rows), sha256=hashlib.sha256(path.read_bytes()).hexdigest())

        release_codes = {"LT", "VA"}
        store("countries.json", [country for country in self.countries if country["code"] in release_codes])
        for code in release_codes:
            store(f"{code}/regions.json", [row for row in self.regions if row["country_code"] == code])
            suffix = "jsonl" if code == "LT" else "json"
            store(f"{code}/cities.{suffix}", [row for row in self.cities if row["country_code"] == code])
        (self.data / "manifest.json").write_text(json.dumps({"files": manifest}), encoding="utf-8")

    def initialize(self, cities=None, duplicate_catalog=False):
        self.database.touch()
        fixture = dict(countries=self.countries, regions=self.regions, cities=self.cities if cities is None else cities, duplicate_catalog=duplicate_catalog)
        subprocess.run(["php", "-r", FIXTURE, str(ROOT / "vendor/autoload.php"), str(self.database), json.dumps(fixture)], check=True)

    def verify_installation(self):
        return subprocess.run([sys.executable, str(VERIFIER), str(self.database), "--data", str(self.data)], text=True, capture_output=True)

    def test_detects_misassigned_settlement_when_country_and_row_count_match(self):
        cities = [dict(row) for row in self.cities]
        cities[0]["region_code"], cities[1]["region_code"] = cities[1]["region_code"], cities[0]["region_code"]
        self.initialize(cities)
        result = self.verify_installation()
        self.assertNotEqual(0, result.returncode)
        self.assertIn("LT settlements: fixture:Vilnius should be linked to LT-VL, found LT-KU", result.stderr)

    def test_detects_missing_source_identity_even_with_an_extra_manual_entry(self):
        cities = [dict(row) for row in self.cities]
        cities[0].update(source=None, external_id=None)
        self.initialize(cities)
        result = self.verify_installation()
        self.assertNotEqual(0, result.returncode)
        self.assertIn("LT settlements: missing 1 release records, including fixture:Vilnius", result.stderr)

    def test_keeps_manual_entries_and_direct_microstate_settlements(self):
        extra = dict(country_code="LT", region_code="LT-VL", name="Manual record", source=None, external_id=None)
        self.initialize([*self.cities, extra])
        checksum = hashlib.sha256(self.database.read_bytes()).hexdigest()
        result = self.verify_installation()
        self.assertEqual(0, result.returncode, result.stderr)
        self.assertEqual(
            "Installed geography verified: 4 countries, 5 regions, 7 settlements\n"
            "Outside release: 2 countries, 2 regions, 3 settlements\n",
            result.stdout,
        )
        self.assertEqual(checksum, hashlib.sha256(self.database.read_bytes()).hexdigest())

    def test_validates_release_checksum_before_matching_identities(self):
        self.initialize()
        with (self.data / "LT/cities.jsonl").open("a", encoding="utf-8") as release:
            release.write(" ")
        result = self.verify_installation()
        self.assertNotEqual(0, result.returncode)
        self.assertIn("Checksum mismatch: LT/cities.jsonl", result.stderr)

    def test_rejects_an_invalid_cross_country_parent(self):
        cities = [dict(row) for row in self.cities]
        cities[0]["region_code"] = "PL-14"
        self.initialize(cities)
        result = self.verify_installation()
        self.assertNotEqual(0, result.returncode)
        self.assertIn("A settlement has an invalid country or region reference", result.stderr)

    def test_rejects_duplicate_geography_catalog(self):
        self.initialize(duplicate_catalog=True)
        result = self.verify_installation()
        self.assertNotEqual(0, result.returncode)
        self.assertIn("Geography still exists in the generic reference catalog", result.stderr)

    def test_does_not_create_a_missing_database(self):
        result = self.verify_installation()
        self.assertNotEqual(0, result.returncode)
        self.assertIn("Installed database does not exist", result.stderr)
        self.assertFalse(self.database.exists())

    def test_connection_flags_reject_writes_to_a_writable_database(self):
        self.initialize()
        check = r"""
require $argv[1];
geographyReadOnly($argv[2]);
try {
    App\Models\Geography\Country::query()->where('code', 'LT')->update(['code' => 'LV']);
    exit(2);
} catch (Illuminate\Database\QueryException $failure) {
    if (! str_contains(strtolower($failure->getMessage()), 'readonly')) {
        fwrite(STDERR, $failure->getMessage());
        exit(3);
    }
}
exit(0);
"""
        result = subprocess.run(["php", "-r", check, str(PHP_VERIFIER), str(self.database)], text=True, capture_output=True)
        self.assertEqual(0, result.returncode, result.stderr)
        self.assertEqual(0, self.verify_installation().returncode)


if __name__ == "__main__":
    unittest.main()
