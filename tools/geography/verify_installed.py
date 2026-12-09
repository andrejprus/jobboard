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


def verify(database):
    manifest = json.loads((DATA / "manifest.json").read_text())
    countries = json.loads((DATA / "countries.json").read_text())
    with sqlite3.connect(database.resolve().as_uri() + "?mode=ro", uri=True, timeout=5) as conn:
        require(conn.execute("PRAGMA quick_check").fetchall() == [("ok",)], "SQLite quick_check failed")
        require(conn.execute("PRAGMA foreign_key_check").fetchone() is None, "SQLite foreign keys failed")
        country_ids = dict(conn.execute("SELECT code, id FROM countries"))
        require(set(country_ids) == {row["code"] for row in countries}, "Installed country codes differ from the release")
        duplicated_catalog = conn.execute(
            "SELECT 1 FROM reference_entries WHERE kind IN ('countries', 'regions', 'cities') LIMIT 1"
        ).fetchone()
        require(duplicated_catalog is None, "Geography still exists in the generic reference catalog")
        regions = dict(conn.execute("SELECT country_id, count(*) FROM regions GROUP BY country_id"))
        cities = dict(conn.execute("SELECT country_id, count(*) FROM cities GROUP BY country_id"))
        for code, country_id in country_ids.items():
            city_file = f"{code}/cities.jsonl" if f"{code}/cities.jsonl" in manifest["files"] else f"{code}/cities.json"
            require(regions.get(country_id, 0) == manifest["files"][f"{code}/regions.json"]["records"], f"Wrong region count for {code}")
            require(cities.get(country_id, 0) == manifest["files"][city_file]["records"], f"Wrong settlement count for {code}")
        for name, (country, region) in CONTROLS.items():
            matched = conn.execute(
                """SELECT 1 FROM cities JOIN regions ON regions.id = cities.region_id
                JOIN countries ON countries.id = regions.country_id
                WHERE cities.name = ? AND cities.type = 'city' AND countries.code = ? AND regions.code = ? LIMIT 1""",
                (name, country, region),
            ).fetchone()
            require(matched is not None, f"Missing or misassigned control city {name}")
        lithuanian_cities = conn.execute("SELECT count(*) FROM cities WHERE country_id = ? AND type = 'city'", (country_ids["LT"],)).fetchone()
        require(lithuanian_cities == (103,), "Lithuanian city count differs from the control list")
        require(conn.execute(
            """SELECT 1 FROM cities JOIN countries ON countries.id = cities.country_id
            WHERE cities.region_id IS NULL AND countries.allows_direct_cities = 0 LIMIT 1"""
        ).fetchone() is None, "A regional country contains a settlement without a region")

    print(f"Installed geography verified: {len(country_ids)} countries, {sum(regions.values())} regions, {sum(cities.values())} settlements")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("database", type=Path)
    verify(parser.parse_args().database)
