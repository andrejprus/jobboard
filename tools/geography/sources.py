"""Public geographic inputs and download metadata. Laravel never imports from these URLs."""

import concurrent.futures
import json
import shutil
import urllib.request
from datetime import datetime, timezone
from pathlib import Path

COUNTRIES = """
LT LV EE PL DE FR IT ES PT NL BE LU AT CZ SK HU RO BG HR SI GR CY MT DK SE FI IE
GB NO CH IS LI UA MD RS ME AL BA MK AD MC SM VA BY RU TR GE AM AZ XK
""".split()
DISABLED = set("BY RU TR GE AM AZ XK".split())
DIRECT = {"MC", "VA"}
LOCALES = "en lt ru pl lv et uk de fr es it pt".split()
NATIVE_LOCALES = dict(zip(COUNTRIES, """
lt lv et pl de fr it es pt nl nl lb de cs sk hu ro bg hr sl el el mt da sv fi ga
en no de is de uk ro sr sr sq bs mk ca fr it it be ru tr ka hy az sq
""".split()))
EXTRA_DUMPS = {
    # These are regions of France or Finland, even though GeoNames distributes them separately.
    "GF": ("FR", "FR-973", "Guyane", "overseas_region"),
    "GP": ("FR", "FR-971", "Guadeloupe", "overseas_region"),
    "MQ": ("FR", "FR-972", "Martinique", "overseas_region"),
    "RE": ("FR", "FR-974", "La Réunion", "overseas_region"),
    "YT": ("FR", "FR-976", "Mayotte", "overseas_region"),
    "AX": ("FI", "FI-01", "Åland", "autonomous_region"),
}
GEONAMES = "https://download.geonames.org/export/dump/"
CLDR = "https://raw.githubusercontent.com/unicode-org/cldr-json/48.1.0/cldr-json/cldr-localenames-full/main/"
SUBDIVISIONS = "https://raw.githubusercontent.com/unicode-org/cldr/release-48-1/common/subdivisions/"
LT = "https://www.registrucentras.lt/aduomenys/?byla=adr_"
LV_DATASET = "https://data.gov.lv/dati/api/3/action/package_show?id=varis-atvertie-dati"
PL = "https://raw.githubusercontent.com/KGPSP/SGR-ANALIZA/main/materialy_referencyjne/teryt-referencyjny-2026-07-17/csv/"
URLS = {
    **{f"{code}.zip": GEONAMES + f"{code}.zip" for code in (*COUNTRIES, *EXTRA_DUMPS)},
    **{name: GEONAMES + name for name in (
        "countryInfo.txt", "admin1CodesASCII.txt", "admin2Codes.txt",
        "featureCodes_en.txt", "alternateNamesV2.zip", "hierarchy.zip",
    )},
    **{f"cldr-{lang}.json": CLDR + f"{lang}/territories.json" for lang in sorted(set(LOCALES) | set(NATIVE_LOCALES.values()))},
    **{f"cldr-subdivisions-{lang}.xml": SUBDIVISIONS + f"{lang}.xml" for lang in LOCALES},
    **{f"lt-{name}.csv": LT + name + ".csv" for name in ("apskritys", "savivaldybes", "gyvenamosios_vietoves")},
    **{f"pl-{kind}.csv": PL + f"{kind}_Urzedowy_2026-07-17.csv" for kind in ("TERC", "SIMC")},
    "ee-places.zip": "https://s3.pilw.io/rp-kemit-kataster/EHAK/asustusyksus_shp.zip",
    "lv-ckan.json": LV_DATASET,
    "de-gv100-ad.zip": "https://www.destatis.de/DE/Themen/Laender-Regionen/Regionales/Gemeindeverzeichnis/Administrativ/Archiv/GV100ADQ/GV100AD3QAktuell.zip?__blob=publicationFile&v=17",
    "de-bkg.zip": "https://daten.gdz.bkg.bund.de/produkte/sonstige/gn250/aktuell/gn250.utm32s.csv.zip",
}
LV_FILES = ("aw_pilseta.csv", "aw_novads.csv", "aw_pagasts.csv", "aw_ciems.csv")


def download(cache: Path, name: str, url: str) -> None:
    data = cache / name
    meta = cache / (name + ".meta.json")
    if data.is_file() and meta.is_file() and json.loads(meta.read_text())["url"] == url:
        return

    temporary = cache / (name + ".part")
    with urllib.request.urlopen(url, timeout=90) as response:
        with temporary.open("wb") as target:
            shutil.copyfileobj(response, target)
        metadata = {
            "url": url,
            "last_modified": response.headers.get("Last-Modified"),
            "retrieved_at": datetime.now(timezone.utc).date().isoformat(),
        }
    temporary.replace(data)
    meta.write_text(json.dumps(metadata), encoding="utf-8")


def fetch_sources(cache: Path) -> dict:
    cache.mkdir(parents=True, exist_ok=True)
    with concurrent.futures.ThreadPoolExecutor(max_workers=10) as pool:
        list(pool.map(lambda item: download(cache, *item), URLS.items()))
        ckan = json.loads((cache / "lv-ckan.json").read_text(encoding="utf-8"))["result"]
        registry = {}
        for resource in ckan["resources"]:
            filename = resource["url"].rsplit("/", 1)[-1]
            if filename in LV_FILES:
                registry[filename] = resource["url"]
        if set(registry) != set(LV_FILES):
            raise ValueError("Incomplete Latvian address registry export")
        list(pool.map(lambda item: download(cache, *item), registry.items()))
    return {
        name: json.loads((cache / (name + ".meta.json")).read_text(encoding="utf-8"))
        for name in sorted((*URLS, *LV_FILES))
    }
