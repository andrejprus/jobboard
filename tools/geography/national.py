"""Registry adapters. Stable IDs and declared parents take precedence over names."""

import csv
import io
import re
import struct
import zipfile
from collections import Counter
from pathlib import Path

from regions import DE_STATES, LT_CODES, PL_REGIONS


def region(country, suffix, name, category, source, external_id):
    return {
        "country_code": country, "code": f"{country}-{suffix}", "name": name, "native_name": name,
        "type": category, "source": source, "external_id": str(external_id),
    }


def settlement(country, parent, name, category, source, external_id, **attributes):
    return {
        "country_code": country, "region_code": parent, "name": name, "native_name": name,
        "type": category, "source": source, "external_id": str(external_id), **attributes,
    }


def csv_file(path: Path, delimiter: str = ","):
    with path.open(encoding="utf-8-sig", newline="") as stream:
        yield from csv.DictReader(stream, delimiter=delimiter)


def lithuania(cache):
    source = "lt_address_register"
    counties = [
        region("LT", LT_CODES[row["ADM_KODAS"]], f'{row["VARDAS_K"]} apskritis', "county", source, row["ADM_KODAS"])
        for row in csv_file(cache / "lt-apskritys.csv", "|")
    ]
    municipality_counties = {
        row["SAV_KODAS"]: f'LT-{LT_CODES[row["ADM_KODAS"]]}'
        for row in csv_file(cache / "lt-savivaldybes.csv", "|")
    }
    categories = {
        "miestas": "city", "miestelis": "town", "kaimas": "village",
        "viensėdis": "homestead", "geležinkelio stotis": "railway_settlement",
    }
    places = [
        settlement("LT", municipality_counties[row["SAV_KODAS"]], row["VARDAS"], categories[row["TIPAS"]], source, row["GYV_KODAS"])
        for row in csv_file(cache / "lt-gyvenamosios_vietoves.csv", "|")
    ]
    if len(counties) != 10 or len(municipality_counties) != 60:
        raise ValueError("Unexpected Lithuanian county or municipality export")
    return counties, places, Counter()


def latvia(cache):
    source = "lv_address_register"

    def active(filename):
        return {row["KODS"]: row for row in csv_file(cache / filename) if row["STATUSS"] == "EKS"}

    municipalities = active("aw_novads.csv")
    parishes = active("aw_pagasts.csv")
    cities = active("aw_pilseta.csv")
    villages = active("aw_ciems.csv")
    top_level_cities = {key: item for key, item in cities.items() if item["VKUR_TIPS"] == "101"}
    roots = {
        row["KODS"]: region("LV", row["ATRIB"], row["SORT_NOS"], "municipality", source, row["KODS"])
        for row in municipalities.values()
    }
    roots.update({
        row["KODS"]: region("LV", row["ATRIB"], row["NOSAUKUMS"], "state_city", source, row["KODS"])
        for row in top_level_cities.values()
    })
    all_places = {**cities, **villages, **parishes}

    def find_root(identifier):
        visited = set()
        while identifier not in roots:
            if identifier in visited or identifier not in all_places:
                raise ValueError(f"Latvian place has no current municipal ancestor: {identifier}")
            visited.add(identifier)
            identifier = all_places[identifier]["VKUR_CD"]
        return roots[identifier]["code"]

    places = []
    for row in [*cities.values(), *villages.values()]:
        key = row["KODS"]
        category = "city" if key in cities else {"106": "village", "116": "hamlet"}[row["TIPS_CD"]]
        places.append(settlement("LV", find_root(key), row["NOSAUKUMS"], category, source, key))
    history = sum(
        row["STATUSS"] != "EKS" for filename in ("aw_pilseta.csv", "aw_ciems.csv", "aw_novads.csv")
        for row in csv_file(cache / filename)
    )
    return list(roots.values()), places, Counter(historical=history)


def dbf_records(raw):
    """Read the fixed-width dBASE attributes from the official EHAK shapefile."""
    count, data_offset, record_length = struct.unpack_from("<IHH", raw, 4)
    fields = []
    offset = 1
    for index in range(32, data_offset - 1, 32):
        name = raw[index:index + 11].split(b"\0")[0].decode("ascii")
        length = raw[index + 16]
        fields.append((name, offset, offset + length))
        offset += length
    for index in range(count):
        start = data_offset + index * record_length
        if raw[start] != ord("*"):
            yield {name: raw[start + left:start + right].decode("cp1257").strip() for name, left, right in fields}


def estonia(cache):
    source = "ee_ehak"
    categories = {"3": "borough", "4": "city", "5": "city", "6": "city_district", "7": "town", "8": "village"}
    with zipfile.ZipFile(cache / "ee-places.zip") as archive:
        rows = list(dbf_records(archive.read("asustusyksus.dbf")))
    counties = {}
    places = []
    city_municipalities = {}
    for row in rows:
        code = str(int(row["MKOOD"]))
        counties[code] = region("EE", code, row["MNIMI"], "county", source, row["MKOOD"])
        name = re.sub(r" (?:linn|alev|alevik|küla|linnaosa)$", "", row["ANIMI"])
        places.append(settlement("EE", f"EE-{code}", name, categories[row["TYYP"]], source, row["AKOOD"]))
        if row["TYYP"] == "6":
            # City districts describe the two city municipalities via ONIMI and OKOOD.
            municipality_name = re.sub(r" linn$", "", row["ONIMI"])
            city_municipalities[row["OKOOD"]] = settlement(
                "EE", f"EE-{code}", municipality_name, "city", source, row["OKOOD"],
            )
    recorded_ids = {row["external_id"] for row in places}
    places.extend(city for key, city in city_municipalities.items() if key not in recorded_ids)
    return list(counties.values()), places, Counter()


def poland(cache):
    source = "pl_teryt"
    regions = [
        region("PL", row["WOJ"], PL_REGIONS[row["WOJ"]], "voivodeship", source, row["WOJ"])
        for row in csv_file(cache / "pl-TERC.csv", ";") if not row["POW"]
    ]
    # GUS WMRODZ settlement types. Integrated parts of another locality retain distinct SIMC IDs.
    categories = {
        "01": "village", "02": "settlement_part", "03": "colony", "04": "settlement",
        "05": "hamlet", "06": "colony_part", "07": "settlement_part", "95": "city_district",
        "96": "city", "98": "city_district", "99": "city_part", "00": "settlement_part",
    }
    places = [
        settlement("PL", f'PL-{row["WOJ"]}', row["NAZWA"], categories[row["RM"]], source, row["SYM"])
        for row in csv_file(cache / "pl-SIMC.csv", ";")
    ]
    if len(regions) != 16:
        raise ValueError("Expected 16 Polish voivodeships")
    return regions, places, Counter()


def germany(cache):
    source = "de_gv_isys"
    gazetteer = "de_bkg_gn250"
    states = []
    official = {}
    stats = Counter()
    with zipfile.ZipFile(cache / "de-gv100-ad.zip") as archive:
        data = next(name for name in archive.namelist() if re.fullmatch(r"GV100AD_\d+\.txt", name))
        with archive.open(data) as raw:
            for row in io.TextIOWrapper(raw, encoding="utf-8-sig"):
                kind = row[:2]
                if kind not in {"10", "60"}:
                    continue
                suffix = DE_STATES[row[10:12]]
                name = row[22:121].strip()
                if kind == "10":
                    states.append(region("DE", suffix, row[22:72].strip(), "state", source, row[10:12]))
                    continue
                classification = row[122:124]
                if classification in {"65", "66"}:
                    stats["unincorporated"] += 1
                    continue
                # AGS retains state/county and municipality, excluding the association code.
                identifier = row[10:18]
                places_with_city_rights = {"61", "62", "63", "67"}
                category = "city" if classification in places_with_city_rights else ("town" if classification == "60" else "municipality")
                # GV suffixes describe legal status and must not overwrite the place name.
                name = name.split(",", 1)[0].strip()
                if identifier in official:
                    raise ValueError(f"Duplicate Destatis AGS: {identifier}")
                official[identifier] = settlement("DE", f"DE-{suffix}", name, category, source, identifier)

    places = list(official.values())
    with zipfile.ZipFile(cache / "de-bkg.zip") as archive:
        with archive.open("gn250/GN250.csv") as data:
            for row in csv.DictReader(io.TextIOWrapper(data, encoding="utf-8-sig"), delimiter=";"):
                if row["OBA"] != "AX_Ortslage" or row["STAAT"] != "DE":
                    continue
                identifier = row["AGS"]
                state = DE_STATES.get(identifier[:2])
                if state is None:
                    stats["unmapped"] += 1
                    continue
                municipality = official.get(identifier)
                if municipality and row["NAME"] == municipality["name"] and row["GEMTEIL"] == "Nein":
                    stats["merged_duplicate"] += 1
                    continue
                # Ortsteile can share a name and a municipality. NNID, not text, identifies them.
                category = "district" if row["GEMTEIL"] == "Ja" else "settlement"
                places.append(settlement("DE", f"DE-{state}", row["NAME"], category, gazetteer, row["NNID"]))
    return states, places, stats


NATIONAL = {"LT": lithuania, "LV": latvia, "EE": estonia, "PL": poland, "DE": germany}
