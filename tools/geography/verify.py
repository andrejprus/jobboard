#!/usr/bin/env python3
"""Verify release integrity and geographic controls independently from the producer."""

import argparse
import hashlib
import json
import re
from collections import Counter, defaultdict
from pathlib import Path

REQUIRED_COUNTRIES = set("""
LT LV EE PL DE FR IT ES PT NL BE LU AT CZ SK HU RO BG HR SI GR CY MT DK SE FI IE
GB NO CH IS LI UA MD RS ME AL BA MK AD MC SM VA BY RU TR GE AM AZ XK
""".split())
INACTIVE_COUNTRIES = set("BY RU TR GE AM AZ XK".split())
DIRECT_COUNTRIES = {"MC", "VA"}
REGION_COUNTS = {
    "LT": 10, "LV": 42, "EE": 15, "PL": 16, "DE": 16, "FR": 18, "IT": 20,
    "ES": 19, "PT": 20, "NL": 12, "BE": 3, "LU": 12, "AT": 9, "CZ": 14, "SK": 8,
    "HU": 20, "RO": 42, "BG": 28, "HR": 21, "SI": 212, "GR": 14, "CY": 6, "MT": 68,
    "DK": 5, "SE": 21, "FI": 19, "IE": 26, "GB": 4, "NO": 15, "CH": 26, "UA": 27,
    "MD": 37, "RS": 25, "ME": 25, "AL": 12, "BA": 3, "AD": 7, "MC": 0, "SM": 9,
    "VA": 0, "BY": 7, "RU": 83, "TR": 81, "GE": 12, "AM": 11, "AZ": 71, "XK": 7,
}
LT_CHECKLIST = {
    "LT-VL": "Vilnius|Elektrėnai|Lentvaris|Grigiškės|Ukmergė|Šalčininkai|Švenčionėliai|Vievis|Švenčionys|Trakai|Nemenčinė|Pabradė|Širvintos|Rūdiškės|Eišiškės|Baltoji Vokė",
    "LT-KU": "Kaunas|Jonava|Kėdainiai|Garliava|Raseiniai|Prienai|Kaišiadorys|Žiežmariai|Ariogala|Birštonas|Vilkija|Ežerėlis|Jieznas",
    "LT-KL": "Klaipėda|Gargždai|Kretinga|Palanga|Neringa|Priekulė|Salantai|Skuodas|Šilutė",
    "LT-SA": "Šiauliai|Radviliškis|Kuršėnai|Joniškis|Naujoji Akmenė|Kelmė|Pakruojis|Akmenė|Tytuvėnai|Venta|Šeduva|Žagarė|Užventis|Linkuva",
    "LT-PN": "Panevėžys|Rokiškis|Biržai|Pasvalys|Kupiškis|Ramygala|Joniškėlis|Vabalninkas|Pandėlys|Obeliai|Subačius",
    "LT-AL": "Alytus|Druskininkai|Varėna|Lazdijai|Simnas|Veisiejai|Daugai",
    "LT-MR": "Marijampolė|Vilkaviškis|Kazlų Rūda|Šakiai|Kybartai|Kalvarija|Kudirkos Naumiestis|Gelgaudiškis|Virbalis",
    "LT-TA": "Tauragė|Jurbarkas|Šilalė|Skaudvilė|Pagėgiai|Smalininkai|Panemunė",
    "LT-TE": "Telšiai|Mažeikiai|Plungė|Rietavas|Viekšniai|Seda|Varniai",
    "LT-UT": "Utena|Visaginas|Anykščiai|Ignalina|Zarasai|Molėtai|Dūkštas|Dusetos|Kavarskas|Troškūnai",
}
CONTROLS = {
    "LV": {
        "LV-0001000": "Rīga", "LV-0002000": "Daugavpils", "LV-0003000": "Jelgava", "LV-0004000": "Jūrmala",
        "LV-0005000": "Liepāja", "LV-0007000": "Ventspils", "LV-0040000": "Ogre", "LV-0052000": "Tukums|Kandava",
        "LV-0026000": "Cēsis|Līgatne", "LV-0048000": "Sigulda", "LV-0033000": "Kuldīga|Skrunda",
        "LV-0051000": "Talsi|Sabile|Stende|Valdemārpils", "LV-0025000": "Bauska|Iecava", "LV-0037000": "Ludza|Kārsava|Zilupe",
    },
    "EE": {
        "EE-37": "Tallinn|Maardu|Keila|Paldiski", "EE-79": "Tartu|Elva|Kallaste",
        "EE-45": "Narva|Kohtla-Järve|Sillamäe|Jõhvi|Kiviõli", "EE-68": "Pärnu|Sindi|Kilingi-Nõmme",
        "EE-60": "Rakvere|Tapa|Kunda", "EE-84": "Viljandi|Mõisaküla|Võhma", "EE-87": "Võru|Antsla",
        "EE-81": "Valga|Tõrva|Otepää", "EE-50": "Jõgeva|Põltsamaa|Mustvee", "EE-52": "Paide|Türi",
        "EE-71": "Rapla", "EE-74": "Kuressaare", "EE-39": "Kärdla", "EE-56": "Haapsalu", "EE-64": "Põlva|Räpina",
    },
    "PL": {
        "PL-02": "Wrocław|Wałbrzych|Legnica|Jelenia Góra", "PL-04": "Bydgoszcz|Toruń|Włocławek|Grudziądz",
        "PL-06": "Lublin|Chełm|Zamość|Biała Podlaska", "PL-08": "Zielona Góra|Gorzów Wielkopolski|Nowa Sól",
        "PL-10": "Łódź|Piotrków Trybunalski|Pabianice", "PL-12": "Kraków|Tarnów|Nowy Sącz|Zakopane",
        "PL-14": "Warszawa|Radom|Płock|Siedlce", "PL-16": "Opole|Nysa|Brzeg",
        "PL-18": "Rzeszów|Przemyśl|Mielec|Krosno", "PL-20": "Białystok|Suwałki|Łomża|Augustów",
        "PL-22": "Gdańsk|Gdynia|Sopot|Słupsk", "PL-24": "Katowice|Gliwice|Częstochowa|Sosnowiec|Bielsko-Biała",
        "PL-26": "Kielce|Ostrowiec Świętokrzyski|Starachowice", "PL-28": "Olsztyn|Elbląg|Ełk|Giżycko",
        "PL-30": "Poznań|Kalisz|Konin|Leszno", "PL-32": "Szczecin|Koszalin|Świnoujście|Kołobrzeg",
    },
    "DE": {
        "DE-BW": "Stuttgart|Mannheim|Karlsruhe|Freiburg im Breisgau|Heidelberg|Ulm",
        "DE-BY": "München|Nürnberg|Augsburg|Regensburg|Würzburg|Ingolstadt", "DE-BE": "Berlin",
        "DE-BB": "Potsdam|Cottbus|Brandenburg an der Havel", "DE-HB": "Bremen|Bremerhaven", "DE-HH": "Hamburg",
        "DE-HE": "Frankfurt am Main|Wiesbaden|Kassel|Darmstadt|Offenbach am Main",
        "DE-MV": "Rostock|Schwerin|Stralsund|Greifswald", "DE-NI": "Hannover|Braunschweig|Oldenburg|Osnabrück|Wolfsburg|Göttingen",
        "DE-NW": "Köln|Düsseldorf|Dortmund|Essen|Duisburg|Bonn|Bochum|Münster|Aachen",
        "DE-RP": "Mainz|Ludwigshafen am Rhein|Koblenz|Trier|Kaiserslautern", "DE-SL": "Saarbrücken|Neunkirchen|Homburg",
        "DE-SN": "Dresden|Leipzig|Chemnitz|Zwickau", "DE-ST": "Magdeburg|Halle|Dessau-Roßlau",
        "DE-SH": "Kiel|Lübeck|Flensburg|Neumünster", "DE-TH": "Erfurt|Jena|Gera|Weimar",
    },
}


def require(condition, message):
    if not condition:
        raise ValueError(message)


def sha256(path):
    digest = hashlib.sha256()
    with path.open("rb") as stream:
        for chunk in iter(lambda: stream.read(1024 * 1024), b""):
            digest.update(chunk)
    return digest.hexdigest()


def verify_country(root, manifest, country, all_region_ids, all_place_ids, selected):
    region_file = f"{country}/regions.json"
    cities_file = next((name for name in (f"{country}/cities.json", f"{country}/cities.jsonl") if name in manifest["files"]), None)
    require(cities_file is not None, f"{country}: missing settlement dataset")
    areas = json.loads((root / region_file).read_text(encoding="utf-8"))
    area_codes = {area["code"] for area in areas}
    require(len(areas) == len(area_codes), f"{country}: duplicate region code")
    if country in REGION_COUNTS:
        require(len(areas) == REGION_COUNTS[country], f"{country}: measured {len(areas)} regions, expected {REGION_COUNTS[country]}")
    for area in areas:
        stable_id = (area["source"], area["external_id"])
        require(stable_id not in all_region_ids, f"{country}: duplicate region source ID {stable_id}")
        all_region_ids.add(stable_id)
        require(area["country_code"] == country and area["code"].startswith(country + "-"), f"{country}: foreign region {area}")
    coverage = manifest["coverage"][country]
    expected_files = manifest["files"]
    require(len(areas) == expected_files[region_file]["records"] == coverage["regions"], f"{country}: region counts disagree")
    counts = Counter()
    control_names = defaultdict(set)
    lithuanian_cities = defaultdict(set)
    translations = sum(len(area.get("labels", {})) for area in areas)
    with (root / cities_file).open(encoding="utf-8") as stream:
        records = map(json.loads, stream) if cities_file.endswith(".jsonl") else json.load(stream)
        for record in records:
            name, key, kind = record["native_name"], record["region_code"], record["type"]
            require(record["country_code"] == country and (key in area_codes or (country in DIRECT_COUNTRIES and key is None)),
                    f"{country}: {name} has invalid parent {key}")
            require(isinstance(name, str) and name and name == name.strip(), f"{country}: invalid native name {name!r}")
            require(re.fullmatch(r"[a-z][a-z0-9_-]*", kind), f"{country}: invalid settlement type {kind!r}")
            sid = (record["source"], record["external_id"])
            require(sid not in all_place_ids, f"{country}: duplicate settlement source ID {sid}")
            all_place_ids.add(sid)
            for coordinate, boundary in (("latitude", 90), ("longitude", 180)):
                require(coordinate not in record or isinstance(record[coordinate], (int, float)) and abs(record[coordinate]) <= boundary,
                        f"{country}: invalid {coordinate} for {name}")
            require("population" not in record or type(record["population"]) is int and record["population"] >= 0,
                    f"{country}: invalid population for {name}")
            counts[kind] += 1
            if (kind == "city" or country == "EE") and country in CONTROLS:
                control_names[key].update((name, *record.get("alternate_names", []), *record.get("labels", {}).values()))
            if country == "LT":
                if kind == "city":
                    lithuanian_cities[key].add(name)
                if kind == "town":
                    control_names[key].add(name)
            translations += len(record.get("labels", {}))
    if country == "LT":
        expected = {key: set(names.split("|")) for key, names in LT_CHECKLIST.items()}
        for key in expected:
            require(lithuanian_cities[key] == expected[key], f"{key}: missing {expected[key] - lithuanian_cities[key]}, unexpected {lithuanian_cities[key] - expected[key]}")
        require(counts["city"] == 103, "LT: city IDs outside the 103-city checklist")
        sample = {"Avižieniai", "Rudamina", "Nemėžis", "Skaidiškės", "Zujūnai", "Pagiriai", "Maišiagala", "Didžioji Riešė"}
        require(sample <= control_names["LT-VL"], f"LT-VL: missing towns {sample - control_names['LT-VL']}")
        require(sum(counts.values()) >= 20_000 and counts["village"] > 18_000, "LT: incomplete register coverage")
    for key, names in CONTROLS.get(country, {}).items():
        missing = set(names.split("|")) - control_names[key]
        require(not missing, f"{key}: missing named controls {missing}")
    require(sum(counts.values()) == coverage["settlements"] == expected_files[cities_file]["records"], f"{country}: settlement counts disagree")
    require(translations == coverage["translations"] and counts == coverage["types"], f"{country}: reported metrics disagree")
    require(coverage["settlements"] > 0, f"{country}: empty settlement dataset")
    if country in selected:
        print(f"{country} verified: {len(areas)} regions, {sum(counts.values())} places, {counts['city']} cities")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("countries", nargs="*")
    parser.add_argument("--data", type=Path, default=Path(__file__).resolve().parents[2] / "database/data/geography")
    options = parser.parse_args()
    root = options.data
    manifest = json.loads((root / "manifest.json").read_text(encoding="utf-8"))
    entries = json.loads((root / "countries.json").read_text(encoding="utf-8"))
    codes = {entry["code"] for entry in entries}
    require(len(entries) == len(codes) == manifest["files"]["countries.json"]["records"] and codes == REQUIRED_COUNTRIES, "Country coverage mismatch")
    require({entry["code"] for entry in entries if not entry["is_active"]} == INACTIVE_COUNTRIES, "Inactive countries mismatch")
    require({entry["code"] for entry in entries if entry["allows_direct_cities"]} == DIRECT_COUNTRIES, "Direct countries mismatch")
    require(next(entry for entry in entries if entry["code"] == "XK")["code_alpha3"] is None, "XK must not masquerade as an official ISO code")
    require(all(set("en lt ru pl lv et uk de fr es it pt".split()) <= entry["labels"].keys() for entry in entries), "Missing country locales")
    chosen = set(options.countries) or codes
    require(chosen <= codes, f"Unknown country codes: {chosen - codes}")
    for path, meta in manifest["files"].items():
        if path == "countries.json" or path.split("/", 1)[0] in chosen:
            require(sha256(root / path) == meta["sha256"], f"Checksum mismatch: {path}")
    region_ids, place_ids = set(), set()
    for country in sorted(chosen):
        verify_country(root, manifest, country, region_ids, place_ids, chosen)
    print("geography verified")


if __name__ == "__main__":
    main()
