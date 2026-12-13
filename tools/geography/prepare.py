#!/usr/bin/env python3
"""Build a reviewable JobBoard geography release from public upstream exports."""

import argparse
import csv
import hashlib
import io
import json
import re
import tempfile
import unicodedata
import zipfile
from collections import Counter, defaultdict
from datetime import datetime, timezone
from pathlib import Path
from zoneinfo import ZoneInfo, ZoneInfoNotFoundError

from national import NATIONAL, region, settlement
from regions import COUNTRY_TYPES, ENDONYMS, IE_CODES, IE_PRINCIPAL, LT_CODES, PL_GEO_CODES, SUFFIXES, TYPES
from sources import COUNTRIES, DIRECT, DISABLED, EXTRA_DUMPS, LOCALES, NATIVE_LOCALES, fetch_sources
from subdivisions import enrich_regions, regional_labels

P_TYPES = {
    "PPLC": "city", "PPLA": "settlement", "PPLA2": "settlement", "PPLA3": "settlement",
    "PPLA4": "settlement", "PPLA5": "settlement", "PPL": "settlement", "PPLL": "locality",
    "PPLX": "district", "PPLF": "village", "PPLG": "settlement", "PPLR": "settlement",
    "PPLS": "settlement", "PPLCD": "settlement", "STLMT": "settlement",
}
NATIONAL_MAPPINGS = {
    "LT": dict(zip(map(str, range(56, 66)), LT_CODES.values())),
    "EE": dict(zip("01 02 03 04 05 07 08 11 12 13 14 18 19 20 21".split(),
                   "37 39 45 52 50 56 60 68 64 71 74 79 81 84 87".split())),
    "PL": PL_GEO_CODES,
    "DE": SUFFIXES["DE"],
    "LV": dict(zip(
        "01 02 03 04 05 06 08 09 10 11 12 13 14 15 16 18 19 20 21 22 23 24 25 27 28 29 30 31 32 33 34 80 90 95 A2 AN B5 C3 C5 C7 D1 DN".split(),
        """0020000 0021000 0024000 0025000 0026000 0002000 0028000 0029000 0031000 0003000
        0030000 0004000 0032000 0033000 0005000 0035000 0037000 0038001 0040000 0042000
        0006000 0043000 0001000 0046000 0051000 0052000 0053000 0054000 0007000 0056000
        0023000 0034000 0036000 0039000 0041000 0022000 0044000 0045000 0047000 0048000 0049000 0027000""".split())),
}
CAPITAL_BY_REGION = {
    "LT": dict(zip(LT_CODES.values(), "Alytus Kaunas Klaipėda Marijampolė Panevėžys Šiauliai Tauragė Telšiai Utena Vilnius".split())),
}
NATIONAL_CAPITALS = {"LT": "Vilnius", "LV": "Rīga", "EE": "Tallinn", "PL": "Warszawa", "DE": "Berlin"}
EXACT_CANONICAL = {
    ("DE", "DE-ST", "Halle (Saale)"): ("Halle",),
    ("DE", "DE-BB", "Cottbus/Chóśebuz"): ("Cottbus", "Chóśebuz"),
    ("DE", "DE-NI", "Oldenburg (Oldb)"): ("Oldenburg",),
}
COUNTRY_EXTRAS = {"GB": ["UK", "Great Britain", "Britain"], "XK": ["XKX"]}
SPECIAL_NAMES = {
    "MC": "Monaco",
}
GEO_NONADMIN = {"00", ""}


def folded(value):
    decomposed = unicodedata.normalize("NFKD", value.casefold())
    return "".join(char for char in decomposed if char.isalnum() and not unicodedata.combining(char))


def open_data(cache, container, member):
    with zipfile.ZipFile(cache / container) as archive, archive.open(member) as data:
        with io.TextIOWrapper(data, encoding="utf-8", newline="") as stream:
            for line in stream:
                yield line.rstrip("\r\n").split("\t")


def country_dump(cache, country):
    return open_data(cache, country + ".zip", country + ".txt")


def code_table(path):
    with path.open(encoding="utf-8", newline="") as stream:
        return {row[0]: row for row in csv.reader(stream, delimiter="\t") if row and not row[0].startswith("#")}


def official_insert(cache):
    return {country: parser(cache) for country, parser in NATIONAL.items()}


def jurisdiction_name(labels, language, fallback):
    return labels.get(language, fallback) if isinstance(labels.get(language, fallback), str) else fallback


def safe_name(name):
    name = unicodedata.normalize("NFC", name.strip())
    if not name or "\n" in name or "\r" in name or len(name) > 255:
        raise ValueError(f"Invalid geographic name: {name!r}")
    return name


def native_locale(country, region_code=None):
    if country == "FI" and region_code == "FI-01":
        return "sv"
    if country == "BE":
        return "nl" if region_code == "BE-VLG" else "fr"
    if country == "CH" and region_code:
        if region_code in {"CH-VD", "CH-GE", "CH-NE", "CH-JU"}:
            return "fr"
        if region_code == "CH-TI":
            return "it"
    if country == "ES":
        return {"ES-CT": "ca", "ES-IB": "ca", "ES-GA": "gl", "ES-PV": "eu", "ES-VC": "ca"}.get(region_code, "es")
    return NATIVE_LOCALES[country]


def alt_names(cache, ids):
    languages = set(LOCALES) | set(NATIVE_LOCALES.values()) | {"ca", "eu", "gl"}
    labels = defaultdict(dict)
    for row in open_data(cache, "alternateNamesV2.zip", "alternateNamesV2.txt"):
        if row[2] not in languages or not row[1].isdigit() or int(row[1]) not in ids:
            continue
        flags = row[4:8]
        if flags[3] == "1" or flags[2] == "1" or not row[3].strip() or len(row[3]) > 255 or row[9]:
            continue
        tag = row[2]
        rank = (flags[0] != "1", flags[1] == "1", int(row[0]))
        place = labels[row[1]]
        if tag not in place or rank < place[tag][0]:
            place[tag] = (rank, row[3])
    return {key: {tag: item[1] for tag, item in tags.items()} for key, tags in labels.items()}


def localize(record, labels, extra=()):
    canonical = record["native_name"]
    localized = {lang: safe_name(value) for lang, value in labels.items()
                 if lang in LOCALES and value != canonical}
    aliases = sorted({safe_name(name) for name in extra if name and name != canonical and name not in localized.values()})
    if localized:
        record["labels"] = localized
    if aliases:
        record["alternate_names"] = aliases


def geo_metadata(row):
    lat, lng = float(row[4]), float(row[5])
    result = {"latitude": lat, "longitude": lng}
    if row[14].isdigit() and int(row[14]) > 0:
        result["population"] = int(row[14])
    if row[17] and valid_zone(row[17]):
        result["timezone"] = row[17]
    if row[7] == "PPLC":
        result["is_capital"] = True
    if row[7] == "PPLA":
        result["is_regional_capital"] = True
    return result


_zones = {}


def valid_zone(name):
    if name not in _zones:
        try:
            ZoneInfo(name)
            _zones[name] = True
        except ZoneInfoNotFoundError:
            _zones[name] = False
    return _zones[name]


def alternate_native(geo, names, country, region_code):
    default = geo[1]
    language = native_locale(country, region_code)
    # Country files normally contain endonyms. Apply curated regional overrides,
    # and prefer local-script gazetteer forms where English romanization dominates.
    if country in {"GR", "UA", "BY", "GE", "AM", "MK", "RS", "BG", "RU"}:
        return safe_name(jurisdiction_name(names, language, default))
    return safe_name(default)


def region_kind(country, code, name, feature_code):
    if country == "MD":
        return {"57": "municipality", "60": "municipality", "62": "municipality",
                "58": "territorial_unit", "51": "autonomous_territory"}.get(feature_code, "district")
    if country == "RU":
        lower = name.casefold()
        for pattern, kind in (("область", "oblast"), ("край", "krai"), ("республика", "republic"),
                              ("округ", "autonomous_okrug")):
            if pattern in lower:
                return kind
        if any(city in lower for city in ("москва", "петербург")):
            return "federal_city"
    if country == "AZ":
        if feature_code == "35":
            return "autonomous_republic"
        if feature_code in {"07", "09", "20", "30", "33", "34", "48", "54", "56", "61", "68"}:
            return "municipality"
    return TYPES.get(code, COUNTRY_TYPES[country])


def create_geo_regions(country, adm1, adm2, all_geo, labels):
    regions = []
    region_paths = {}
    region_ids = {}
    if country in DIRECT:
        return regions, region_paths, region_ids
    second_order = country in {"IE", "RS", "IS"}
    admin = adm2 if second_order else adm1
    for key, row in admin.items():
        if not key.startswith(country + ".") or row[-1] not in all_geo:
            continue
        local_key = key.split(".", 1)[1]
        geo = all_geo[row[-1]]
        if country == "IE":
            suffix = IE_CODES.get(local_key)
            if suffix is None:
                continue
        elif country == "RS":
            suffix = local_key.split(".")[1].zfill(2)
        elif country == "IS":
            suffix = local_key.split(".")[1]
        else:
            suffix = SUFFIXES.get(country, {}).get(local_key, local_key)
        code = f"{country}-{suffix}"
        region_paths[local_key] = code
        region_ids[geo[0]] = code
        if country == "IE" and IE_PRINCIPAL.get(suffix, local_key) != local_key:
            continue

        names = labels.get(geo[0], {})
        name = ENDONYMS.get(code) or jurisdiction_name(names, native_locale(country, code), geo[1])
        if country == "IE" and not name.startswith("Contae ") and names.get("ga") is None:
            # Preserve the source's modern authority name if a local form is unavailable.
            name = geo[1]
        record = region(country, suffix, safe_name(name), region_kind(country, code, name, local_key), "geonames", geo[0])
        localize(record, names, (row[1], row[2], geo[1], geo[2]))
        regions.append(record)
    return regions, region_paths, region_ids


def hierarchy_groups(cache, all_geo):
    hierarchy = defaultdict(set)
    for parent, child, kind in open_data(cache, "hierarchy.zip", "hierarchy.txt"):
        if kind == "ADM" and parent in all_geo:
            hierarchy[child].add(parent)
    return hierarchy


def national_path(country, geo, official_codes):
    suffix = NATIONAL_MAPPINGS[country].get(geo[10])
    code = f"{country}-{suffix}"
    return code if code in official_codes else None


def enrich_national(country, regions, places, geo_rows, labels, adm1, stats):
    paths = {region["code"] for region in regions}
    exact = defaultdict(list)
    alternatives = defaultdict(list)
    national_names = Counter((place["region_code"], folded(place["name"])) for place in places)
    legal_names = Counter((place["region_code"], folded(place["name"])) for place in places
                          if place["type"] in {"city", "town"})
    for geo in geo_rows:
        if geo[6] != "P" or geo[7] not in P_TYPES:
            continue
        parent = national_path(country, geo, paths)
        if parent is None:
            continue
        for name in {geo[1], geo[2], labels.get(geo[0], {}).get(NATIVE_LOCALES[country])} - {None, ""}:
            exact[parent, folded(name)].append(geo)
        alternatives[folded(geo[1])].append((parent, geo))
    for place in places:
        parent = place["region_code"]
        name = place["name"]
        if NATIONAL_CAPITALS[country] == name and place["type"] == "city":
            place["is_capital"] = True
        regional_capitals = CAPITAL_BY_REGION.get(country, {})
        if regional_capitals.get(parent.split("-", 1)[1]) == name and place["type"] == "city":
            place["is_regional_capital"] = True
        extras = EXACT_CANONICAL.get((country, parent, name), ())
        matching_names = legal_names if place["type"] in {"city", "town"} else national_names
        if matching_names[parent, folded(name)] != 1:
            if extras:
                localize(place, {}, extras)
            continue
        candidates = {}
        for variant in (name, *extras):
            for geo in exact[parent, folded(variant)]:
                candidates[geo[0]] = geo
        if place["type"] in {"city", "town"}:
            seats = [item for item in candidates.values() if item[7].startswith("PPLA") or item[7] == "PPLC"]
            if len(seats) == 1:
                candidates = {seats[0][0]: seats[0]}
        if len(candidates) != 1:
            if not candidates and place["type"] == "city":
                foreign = alternatives[folded(name)]
                if len(foreign) == 1 and foreign[0][0] != parent:
                    stats["corrected_parent"] += 1
            if extras:
                localize(place, {}, extras)
            continue
        geo = next(iter(candidates.values()))
        if place["type"] in {"village", "city_part", "city_district", "hamlet", "settlement_part", "homestead"} and geo[7] in {"PPLC", "PPLA"}:
            continue
        properties = geo_metadata(geo)
        properties.pop("is_capital", None)
        if place["type"] != "city":
            properties.pop("is_regional_capital", None)
        place.update(properties)
        localize(place, labels.get(geo[0], {}), (*extras, geo[1], geo[2]))

    reverse = {value: key for key, value in NATIONAL_MAPPINGS[country].items()}
    for record in regions:
        geo_code = reverse.get(record["code"].split("-", 1)[1])
        geo = adm1.get(f"{country}.{geo_code}")
        if geo:
            localize(record, labels.get(geo[-1], {}), (geo[1], geo[2]))
    return regions, places, stats


def preferred_parent(country, geo, region_paths, region_ids, hierarchy, admin2):
    if country in DIRECT:
        return None, False
    admin1_code, admin2_code = geo[10:12]
    if country == "IE" and admin1_code == "M" and admin2_code == "27":
        # Historic Waterford City is included with its current combined city/county.
        admin2_code = "44"
    local_key = f"{admin1_code}.{admin2_code}" if country in {"IE", "RS", "IS"} else admin1_code
    if local_key in region_paths:
        return region_paths[local_key], False
    explicit = {region_ids[parent] for parent in hierarchy.get(geo[0], ()) if parent in region_ids}
    if len(explicit) == 1:
        return next(iter(explicit)), True
    if country not in {"IE", "RS", "IS"} and admin2_code:
        matches = {region_paths[key.split(".")[1]] for key in admin2
                   if key.startswith(country + ".") and key.endswith("." + admin2_code)
                   and key.split(".")[1] in region_paths}
        if len(matches) == 1:
            # A matching code with an explicit, different admin1 is a disagreement.
            if admin1_code in GEO_NONADMIN:
                return next(iter(matches)), True
    return None, False


def generate_geo_places(cache, country, labels, regions, paths, ids, hierarchy, admin2, features):
    places = []
    stats = Counter()
    seen = set()
    datasets = [(country, None), *((code, spec[1]) for code, spec in EXTRA_DUMPS.items() if spec[0] == country)]
    for dump, fixed in datasets:
        for geo in country_dump(cache, dump):
            if geo[6] != "P":
                continue
            if geo[8] != dump:
                stats["foreign_country"] += 1
                continue
            if geo[7] not in P_TYPES or ("P." + geo[7]) not in features:
                stats["excluded_feature"] += 1
                continue
            parent, corrected = (fixed, False) if fixed else preferred_parent(country, geo, paths, ids, hierarchy, admin2)
            if parent is None and country not in DIRECT:
                stats["unmapped"] += 1
                continue
            if geo[0] in seen:
                stats["duplicate_source_id"] += 1
                continue
            seen.add(geo[0])
            if corrected:
                stats["corrected_parent"] += 1
            names = labels.get(geo[0], {})
            name = alternate_native(geo, names, country, parent)
            properties = geo_metadata(geo)
            if fixed and properties.pop("is_capital", False):
                properties["is_regional_capital"] = True
            item = settlement(country, parent, name, P_TYPES[geo[7]], "geonames", geo[0], **properties)
            if country == "MC" and geo[7] == "PPLC":
                item["name"] = item["native_name"] = SPECIAL_NAMES[country]
            localize(item, names, (geo[1], geo[2]))
            places.append(item)
    return regions, places, stats


def countries(cache):
    locale_names = {}
    for locale in set(LOCALES) | set(NATIVE_LOCALES.values()):
        data = json.loads((cache / f"cldr-{locale}.json").read_text(encoding="utf-8"))
        locale_names[locale] = data["main"][locale]["localeDisplayNames"]["territories"]
    entries = []
    details = code_table(cache / "countryInfo.txt")
    for code in COUNTRIES:
        row = details[code]
        primary = row[4]
        native = locale_names[NATIVE_LOCALES[code]].get(code, primary)
        labels = {locale: locale_names[locale].get(code, primary) for locale in LOCALES}
        entry = {
            "code": code, "code_alpha3": row[1] if code != "XK" else None,
            "name": primary, "native_name": native, "currency_code": row[10] or None,
            "phone_code": ("+" + row[12]) if row[12] else None, "is_active": code not in DISABLED,
            "allows_direct_cities": code in DIRECT, "labels": labels,
        }
        if code in COUNTRY_EXTRAS:
            entry["alternate_names"] = COUNTRY_EXTRAS[code]
        entries.append(entry)
    return entries


def output_file(output, relative, rows, manifest, *, lines=False):
    target = output / relative
    target.parent.mkdir(parents=True, exist_ok=True)
    with target.open("w", encoding="utf-8", newline="\n") as stream:
        if lines:
            for row in rows:
                stream.write(json.dumps(row, ensure_ascii=False, separators=(",", ":"), allow_nan=False) + "\n")
        else:
            json.dump(rows, stream, ensure_ascii=False, indent=2, allow_nan=False)
            stream.write("\n")
    with target.open("rb") as stream:
        sha = hashlib.sha256()
        for chunk in iter(lambda: stream.read(1024 * 1024), b""):
            sha.update(chunk)
    manifest[relative] = {"records": len(rows), "sha256": sha.hexdigest()}


def source_details(metadata):
    descriptions = {
        "geonames": ("GeoNames", "CC BY 4.0", "https://creativecommons.org/licenses/by/4.0/", "https://www.geonames.org/"),
        "cldr": ("Unicode® CLDR 48.1", "Unicode License v3", "https://www.unicode.org/license.txt", "https://cldr.unicode.org/"),
        "lt_address_register": ("VĮ Registrų centras, Address Register", "CC BY 4.0", "https://creativecommons.org/licenses/by/4.0/", "https://data.gov.lt/datasets/1287/"),
        "lv_address_register": ("Valsts zemes dienests, Valsts adrešu reģistrs", "CC BY 4.0", "https://creativecommons.org/licenses/by/4.0/", "https://data.gov.lv/dati/dataset/varis-atvertie-dati"),
        "ee_ehak": ("Haldus- ja asustusjaotus: Maa- ja Ruumiamet 09.11.2026", "Maa- ja Ruumiamet open data terms", "https://kataster.ee/sites/default/files/documents/2024-03/MTP_andmeteenuste_kasutustingimused.pdf", "https://geoportaal.maaruum.ee/est/Ruumiandmed/Haldus-ja-asustusjaotus-p119.html"),
        "pl_teryt": ("Główny Urząd Statystyczny, TERYT (TERC and SIMC), 2026-01-01", "Public-sector reuse with attribution", "https://bip.stat.gov.pl/kontakt/ponowne-wykorzystywanie-informacji-sektora-publicznego/", "https://eteryt.stat.gov.pl/"),
        "de_gv_isys": ("Statistisches Bundesamt (Destatis), GV100AD, 30.09.2026", "Reuse with attribution", "https://www.destatis.de/DE/Service/Impressum/copyright-allgemein.html", "https://www.destatis.de/DE/Themen/Laender-Regionen/Regionales/Gemeindeverzeichnis/_inhalt.html"),
        "de_bkg_gn250": ("© BKG (2026), data status 31.12.2024", "dl-de/by-2-0", "https://www.govdata.de/dl-de/by-2-0", "https://www.bkg.bund.de"),
    }
    sources = {}
    for key, values in descriptions.items():
        publisher, license_name, license_url, source_url = values
        sources[key] = {"publisher": publisher, "license": license_name, "license_url": license_url, "url": source_url}
    sources["de_bkg_gn250"]["data_providers"] = "https://sgx.geodatenzentrum.de/web_public/gdz/datenquellen/datenquellen_gn250.pdf"
    for filename, details in metadata.items():
        key = next((key for prefix, key in (
            ("cldr-", "cldr"), ("lt-", "lt_address_register"), ("lv-", "lv_address_register"),
            ("aw_", "lv_address_register"), ("ee-", "ee_ehak"), ("pl-", "pl_teryt"),
            ("de-gv", "de_gv_isys"), ("de-bkg", "de_bkg_gn250"),
        ) if filename.startswith(prefix)), "geonames")
        sources[key].setdefault("files", {})[filename] = details
    return sources


def prepare(cache, output):
    metadata = fetch_sources(cache)
    subdivisions = regional_labels(lambda name: (cache / name).read_bytes())
    national = official_insert(cache)
    adm1 = code_table(cache / "admin1CodesASCII.txt")
    adm2 = code_table(cache / "admin2Codes.txt")
    features = code_table(cache / "featureCodes_en.txt")
    admin_ids, place_ids = set(), set()
    all_geo = {}
    for country in (*COUNTRIES, *EXTRA_DUMPS):
        for geo in country_dump(cache, country):
            if geo[7] in {"ADM1", "ADM2", "PCLI", "PCLD"}:
                all_geo[geo[0]] = geo
                admin_ids.add(int(geo[0]))
            if geo[6] == "P" and geo[7] in P_TYPES:
                place_ids.add(int(geo[0]))
    labels = alt_names(cache, admin_ids | place_ids)
    hierarchy = hierarchy_groups(cache, all_geo)
    manifest_files = {}
    coverage = {}
    output.mkdir(parents=True, exist_ok=True)
    output_file(output, "countries.json", countries(cache), manifest_files)
    for country in COUNTRIES:
        if country in national:
            areas, places, stats = national.pop(country)
            areas, places, stats = enrich_national(country, areas, places, country_dump(cache, country), labels, adm1, stats)
        else:
            areas, paths, ids = create_geo_regions(country, adm1, adm2, all_geo, labels)
            for dump, (parent, code, name, type_) in EXTRA_DUMPS.items():
                if country == parent:
                    entity = next(geo for geo in all_geo.values() if geo[8] == dump and geo[7] in {"PCLI", "PCLD"})
                    area = region(country, code.split("-", 1)[1], name, type_, "geonames", entity[0])
                    localize(area, labels.get(entity[0], {}), (entity[1],))
                    areas.append(area)
            areas, places, stats = generate_geo_places(cache, country, labels, areas, paths, ids, hierarchy, adm2, features)
        areas.sort(key=lambda row: row["code"])
        enrich_regions(areas, subdivisions)
        places.sort(key=lambda row: (row["region_code"] or "", row["name"], row["source"], row["external_id"]))
        if not places or (not areas and country not in DIRECT):
            raise ValueError(f"Empty required geography for {country}: {stats}")
        codes = {area["code"] for area in areas}
        if len(areas) != len(codes) or any(row["region_code"] not in codes and not (country in DIRECT and row["region_code"] is None) for row in places):
            raise ValueError(f"Invalid geographic joins in {country}")

        output_file(output, f"{country}/regions.json", areas, manifest_files)
        output_file(output, f"{country}/cities.jsonl", places, manifest_files, lines=True)
        duplicates = stats["duplicate_source_id"] + stats["merged_duplicate"]
        skipped = sum(count for key, count in stats.items() if key not in {"duplicate_source_id", "merged_duplicate", "corrected_parent"})
        coverage[country] = {
            "regions": len(areas),
            "settlements": len(places),
            "types": dict(sorted(Counter(place["type"] for place in places).items())),
            "translations": sum(len(row.get("labels", {})) for row in [*areas, *places]),
            "skipped": skipped,
            "duplicates": duplicates,
            "corrected_links": stats["corrected_parent"],
            "details": dict(stats),
        }
        print(f"{country}: {len(areas)} regions, {len(places)} settlements", flush=True)

    date = metadata["countryInfo.txt"]["retrieved_at"]
    manifest = {
        "version": date + ".1",
        "retrieved_at": date,
        "license_notice": "Selected records, converted hierarchy and labels. Individual source licensing and exceptions apply.",
        "sources": source_details(metadata),
        "files": manifest_files,
        "coverage": coverage,
    }
    (output / "manifest.json").write_text(json.dumps(manifest, ensure_ascii=False, indent=2) + "\n", encoding="utf-8")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--output", type=Path, required=True, help="directory for the staged dataset")
    parser.add_argument("--cache", type=Path, help="directory containing downloaded source archives")
    options = parser.parse_args()
    default_output = Path(__file__).resolve().parents[2] / "database" / "data" / "geography"
    if options.output.resolve() == default_output.resolve() and (default_output / "manifest.json").exists():
        parser.error("prepare into a staging directory and validate before replacing a checked-in release")
    if options.cache:
        prepare(options.cache, options.output)
    else:
        with tempfile.TemporaryDirectory(prefix="jobboard-geography-sources-") as directory:
            prepare(Path(directory), options.output)


if __name__ == "__main__":
    main()
