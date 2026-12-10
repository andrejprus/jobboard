"""Check the installed SQLite geography release through a read-only connection."""

import argparse
import json
import sqlite3
from pathlib import Path


DATA = Path(__file__).resolve().parents[2] / "database" / "data" / "geography"
CONTROLS = {
    "Vilnius": ("LT", "LT-VL"),
    "Kaunas": ("LT", "LT-KU"),
    "Klaipėda": ("LT", "LT-KL"),
    "Warszawa": ("PL", "PL-14"),
    "München": ("DE", "DE-BY"),
}


def require(condition, message):
    if not condition:
        raise ValueError(message)


def expected_parents(root, filename, info, country, parent_field):
    parents = {}
    with (root / filename).open(encoding="utf-8") as stream:
        rows = map(json.loads, stream) if filename.endswith(".jsonl") else json.load(stream)
        for row in rows:
            key = (row["source"], str(row["external_id"]))
            require(row["country_code"] == country and key not in parents, f"Unexpected or duplicate entry {key} in {filename}")
            parents[key] = row[parent_field]
    require(len(parents) == info["records"], f"Wrong record count in {filename}")
    return parents


def verify_parents(expected, installed, scope):
    extras = 0
    for source, external_id, parent in installed:
        key = (source, external_id)
        if key not in expected:
            extras += 1
            continue
        known = expected.pop(key)
        require(parent == known, f"{scope}: {source}:{external_id} should be linked to {known}, found {parent}")
    if expected:
        source, external_id = next(iter(expected))
        raise ValueError(f"{scope}: missing {len(expected)} release records, including {source}:{external_id}")
    return extras


def verify(database, data=DATA):
    manifest = json.loads((data / "manifest.json").read_text(encoding="utf-8"))
    countries = json.loads((data / "countries.json").read_text(encoding="utf-8"))
    with sqlite3.connect(database.resolve().as_uri() + "?mode=ro", uri=True, timeout=5) as conn:
        conn.execute("BEGIN")
        require(conn.execute("PRAGMA quick_check").fetchall() == [("ok",)], "SQLite quick_check failed")
        require(conn.execute("PRAGMA foreign_key_check").fetchone() is None, "SQLite foreign keys failed")
        country_ids = dict(conn.execute("SELECT code, id FROM countries"))
        codes = {row["code"] for row in countries}
        require(codes <= country_ids.keys(), f"Missing installed countries: {codes - country_ids.keys()}")
        duplicated_catalog = conn.execute(
            "SELECT 1 FROM reference_entries WHERE kind IN ('countries', 'regions', 'cities') LIMIT 1"
        ).fetchone()
        require(duplicated_catalog is None, "Geography still exists in the generic reference catalog")
        regions = dict(conn.execute("SELECT country_id, count(*) FROM regions GROUP BY country_id"))
        cities = dict(conn.execute("SELECT country_id, count(*) FROM cities GROUP BY country_id"))
        files = manifest["files"]
        extra_regions = extra_cities = 0
        for code in sorted(codes):
            country_id = country_ids[code]
            region_file = f"{code}/regions.json"
            city_file = f"{code}/cities.jsonl" if f"{code}/cities.jsonl" in files else f"{code}/cities.json"
            extra_regions += verify_parents(expected_parents(data, region_file, files[region_file], code, "code"),
                conn.execute("SELECT source, external_id, code FROM regions WHERE country_id = ?", (country_id,)), f"{code} regions")
            extra_cities += verify_parents(expected_parents(data, city_file, files[city_file], code, "region_code"),
                conn.execute("""SELECT cities.source, cities.external_id, regions.code FROM cities
                               LEFT JOIN regions ON regions.id = cities.region_id WHERE cities.country_id = ?""", (country_id,)), f"{code} settlements")
        for name, (country, region) in CONTROLS.items():
            matched = conn.execute(
                """SELECT 1 FROM cities JOIN regions ON regions.id = cities.region_id
                JOIN countries ON countries.id = regions.country_id
                WHERE cities.name = ? AND cities.type = 'city' AND countries.code = ? AND regions.code = ? LIMIT 1""",
                (name, country, region),
            ).fetchone()
            require(matched is not None, f"Missing or misassigned control city {name}")
        require(conn.execute(
            """SELECT 1 FROM cities JOIN countries ON countries.id = cities.country_id
            WHERE cities.region_id IS NULL AND countries.allows_direct_cities = 0 LIMIT 1"""
        ).fetchone() is None, "A regional country contains a settlement without a region")

    print(f"Installed geography verified: {len(country_ids)} countries, {sum(regions.values())} regions, {sum(cities.values())} settlements")
    if extra_regions or extra_cities or set(country_ids) - codes:
        outside = [country_ids[code] for code in set(country_ids) - codes]
        print(f"Outside release: {len(outside)} countries, {extra_regions + sum(regions.get(key, 0) for key in outside)} regions, "
              f"{extra_cities + sum(cities.get(key, 0) for key in outside)} settlements")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("database", type=Path)
    parser.add_argument("--data", type=Path, default=DATA)
    options = parser.parse_args()
    verify(options.database, options.data)
